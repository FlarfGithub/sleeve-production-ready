<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ReleaseIntakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_creation_replays_the_same_intent_and_scopes_keys_to_the_artist(): void
    {
        $this->actingAs(User::factory()->create());
        $path = '/api/v1/releases';
        $intent = ['title' => 'Second Chances', 'release_type' => 'ep', 'request_id' => (string) Str::uuid()];
        $id = $this->postJson($path, $intent)->assertCreated()->json('id');
        DB::table('releases')->where('id', $id)->update(['title' => 'Edited later']);
        $this->postJson($path, $intent)->assertOk()->assertJsonPath('id', $id);
        $this->postJson($path, array_replace($intent, ['title' => 'Different project']))->assertConflict();
        $artist = DB::table('releases')->where('id', $id)->value('artist_id');
        $this->assertSame(1, DB::table('releases')->where('artist_id', $artist)->count());
        $this->postJson($path, array_replace($intent, ['request_id' => (string) Str::uuid()]))->assertCreated();
        $this->actingAs(User::factory()->create());
        $other = $this->postJson($path, $intent)->assertCreated()->json('id');
        $this->assertNotSame($id, $other);
    }

    public function test_duplicate_upload_restores_missing_bytes_without_reactivating_rights_and_checks_video_duration(): void
    {
        $disk = Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $id = $this->postJson('/api/v1/releases', ['title' => 'Restored', 'release_type' => 'single'])->assertCreated()->json('id');
        $path = '/api/v1/releases/'.$id.'/assets';
        $source = $disk->path('fixture.wav');
        Process::run(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=16', $source])->throw();
        $upload = fn (string $file, string $role) => $this->post($path, [
            'file' => new UploadedFile($file, basename($file), test: true), 'role' => $role, 'rights_consent' => true,
        ], ['Accept' => 'application/json']);
        $asset = $upload($source, 'master')->assertCreated()->json('asset_id');
        $key = DB::table('media_assets')->where('id', $asset)->value('object_key');
        $disk->delete($key);
        $this->get($path.'/'.$asset.'/preview')->assertNotFound();
        $upload($source, 'master')->assertOk()->assertExactJson(['asset_id' => $asset, 'existed' => true]);
        $disk->assertExists($key);
        $this->assertSame(hash_file('sha256', $source), hash_file('sha256', $disk->path($key)));
        $this->get($path.'/'.$asset.'/preview')->assertOk();
        $disk->put($key, 'damaged existing object');
        $upload($source, 'master')->assertOk()->assertJsonPath('asset_id', $asset);
        $this->assertSame(hash_file('sha256', $source), hash_file('sha256', $disk->path($key)));
        DB::table('media_assets')->where('id', $asset)->update(['rights_consent' => false]);
        $upload($source, 'master')->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->getJson($path)->assertExactJson(['assets' => []]);

        $clip = $disk->path('short-video.mp4');
        Process::run(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=blue:s=240x240:d=1',
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=4', '-threads', '1', '-c:v', 'libx264', '-c:a', 'aac', $clip])->throw();
        $upload($clip, 'phone_clip')->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('media_assets', 1);
    }

    public function test_distribution_rejects_unavailable_sources_and_replays_the_initial_receipt(): void
    {
        $disk = Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $release = $this->postJson('/api/v1/releases', ['title' => 'Approved', 'release_type' => 'single'])->assertCreated()->json('id');
        $artist = DB::table('releases')->where('id', $release)->value('artist_id');
        $files = ['master' => 'source.wav', 'mastered' => 'approved.wav', 'cover' => 'cover.png'];
        $assets = [];
        foreach ($files as $role => $file) {
            $key = 'assets/'.$file;
            $disk->put($key, $file);
            $assets[$role] = DB::table('media_assets')->insertGetId([
                'release_id' => $release, 'artist_id' => $artist, 'role' => $role,
                'mime_type' => $role === 'cover' ? 'image/png' : 'audio/wav',
                'object_key' => $key, 'sha256' => hash('sha256', $file), 'rights_consent' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $run = DB::table('mastering_runs')->insertGetId([
            'release_id' => $release, 'source_asset_id' => $assets['master'], 'status' => 'completed',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $candidate = DB::table('mastering_candidates')->insertGetId([
            'release_id' => $release, 'source_asset_id' => $assets['master'], 'run_id' => $run,
            'asset_id' => $assets['mastered'], 'profile' => 'warm', 'measurements' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('mastering_approvals')->insert([
            'release_id' => $release, 'source_asset_id' => $assets['master'], 'asset_id' => $assets['mastered'],
            'candidate_id' => $candidate, 'approved_at' => now(),
        ]);
        $path = '/api/v1/releases/'.$release.'/distribution';
        $body = ['cover_asset_id' => $assets['cover'], 'artwork_approved' => true, 'platforms' => ['spotify', 'apple_music']];
        $disk->delete('assets/cover.png');
        $this->postJson($path, $body)->assertUnprocessable()->assertJsonValidationErrors('release');
        $disk->put('assets/cover.png', 'cover.png');
        DB::table('media_assets')->where('id', $assets['mastered'])->update(['rights_consent' => false]);
        $this->postJson($path, $body)->assertUnprocessable()->assertJsonValidationErrors('release');
        DB::table('media_assets')->where('id', $assets['mastered'])->update(['rights_consent' => true]);
        $disk->delete('assets/source.wav');
        $this->postJson($path, $body)->assertUnprocessable()->assertJsonValidationErrors('release');
        $this->assertDatabaseCount('distribution_revisions', 0);
        $disk->put('assets/source.wav', 'source.wav');

        $disk->put('assets/cover.png', 'corrupted cover bytes');
        $this->postJson($path, $body)->assertUnprocessable()->assertJsonValidationErrors('release');
        $disk->put('assets/cover.png', 'cover.png');
        DB::table('media_assets')->where('id', $assets['master'])->update(['rights_consent' => false]);
        $this->postJson($path, $body)->assertUnprocessable()->assertJsonValidationErrors('release');
        DB::table('media_assets')->where('id', $assets['master'])->update(['rights_consent' => true]);

        $this->postJson($path, $body)->assertOk()->assertJsonPath('distribution.revision', 1);
        $this->postJson($path, array_replace($body, ['platforms' => array_reverse($body['platforms'])]))
            ->assertOk()->assertJsonPath('distribution.revision', 1);
        $this->postJson($path, $body + ['title' => 'Different title'])->assertConflict();
        $this->assertDatabaseCount('distribution_revisions', 1);
        $this->assertDatabaseCount('distribution_destinations', 2);
        $this->assertDatabaseCount('mock_distribution_slots', 1);
        $this->getJson($path)->assertJsonPath('terms.used', 1)->assertJsonPath('terms.limit', 1);
        $this->postJson("$path/apple_music/resubmit", ['title' => 'Corrected', 'artwork_approved' => true])->assertOk();
        $this->assertDatabaseCount('mock_distribution_slots', 1);
        $slot = DB::table('mock_distribution_slots')->value('id');
        $report = ['slot' => $slot, 'platform' => 'spotify', 'grossCents' => 10000, 'plan' => 'Free',
            'month' => now('UTC')->startOfMonth()->toDateString(), 'confirm' => true];
        $this->postJson('/api/workspace/royalties/reports', $report)->assertNotFound();
        $this->postJson("$path/spotify/advance")->assertOk();
        $this->postJson('/api/workspace/royalties/reports', $report)->assertCreated()->assertJsonPath('balance.available', 8000);
        $this->postJson('/api/workspace/royalties/reports', ['platform' => 'apple_music'] + $report)->assertNotFound();
    }
}
