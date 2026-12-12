<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ReleaseDraftTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_updates_require_current_version_and_ownership(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner);
        $id = $this->postJson('/api/v1/releases', [
            'title' => 'First', 'release_type' => 'single',
        ])->assertCreated()->json('id');

        $path = '/api/v1/releases/'.$id;
        $this->getJson('/api/v1/releases')->assertOk()->assertJsonPath('releases.0.draft_version', 1);
        $first = ['title' => 'Second', 'release_type' => 'ep', 'release_date' => '2027-01-20', 'draft_version' => 1];
        $this->patchJson($path, $first)->assertOk()->assertJsonPath('release.draft_version', 2);
        $this->patchJson($path, [...$first, 'title' => 'Stale'])->assertStatus(409);
        $this->getJson('/api/v1/releases')->assertJsonPath('releases.0.title', 'Second')
            ->assertJsonPath('releases.0.release_type', 'ep');
        $this->actingAs($other)->patchJson($path, [...$first, 'draft_version' => 2])->assertNotFound();
        $this->getJson($path.'/readiness')->assertNotFound();
        $this->actingAs($owner)->getJson($path.'/readiness')->assertOk()
            ->assertJsonPath('ready', false)->assertJsonCount(2, 'issues');
    }

    public function test_tracklist_saves_ordered_metadata_with_version_and_ownership_checks(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner);
        $id = $this->postJson('/api/v1/releases', [
            'title' => 'An EP', 'release_type' => 'ep',
        ])->assertCreated()->json('id');
        $artistId = DB::table('releases')->where('id', $id)->value('artist_id');
        $firstId = DB::table('media_assets')->insertGetId([
            'artist_id' => $artistId, 'release_id' => $id, 'role' => 'master',
            'sha256' => str_repeat('a', 64), 'object_key' => 'test/one.wav',
            'mime_type' => 'audio/wav', 'rights_consent' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $secondId = DB::table('media_assets')->insertGetId([
            'artist_id' => $artistId, 'release_id' => $id, 'role' => 'master',
            'sha256' => str_repeat('b', 64), 'object_key' => 'test/two.wav',
            'mime_type' => 'audio/wav', 'rights_consent' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $tracks = [
            ['source_asset_id' => $secondId, 'title' => 'Finale', 'primary_artist' => 'Artist',
                'featuring' => 'Guest', 'credits' => 'Producer', 'explicit' => true,
                'language' => 'ro', 'territories' => 'Worldwide', 'isrc' => 'ROABC2600001'],
            ['source_asset_id' => $firstId, 'title' => 'Intro', 'primary_artist' => 'Artist',
                'explicit' => false],
        ];
        $path = '/api/v1/releases/'.$id.'/tracklist';
        $this->putJson($path, ['draft_version' => 1, 'tracks' => $tracks])
            ->assertOk()->assertJsonPath('draft_version', 2)
            ->assertJsonPath('tracks.0.title', 'Finale')
            ->assertJsonPath('tracks.0.position', 1)
            ->assertJsonPath('tracks.1.position', 2);
        $this->getJson($path)->assertOk()->assertJsonCount(2, 'tracks')
            ->assertJsonPath('tracks.0.source_asset_id', $secondId);
        $this->putJson($path, ['draft_version' => 1, 'tracks' => $tracks])->assertStatus(409);
        $this->putJson($path, ['draft_version' => 2, 'tracks' => [$tracks[0]]])->assertUnprocessable();
        $this->actingAs($other)->getJson($path)->assertNotFound();
        $this->putJson($path, ['draft_version' => 2, 'tracks' => $tracks])->assertNotFound();
        $this->actingAs($owner)->getJson('/api/v1/releases')
            ->assertJsonPath('releases.0.draft_version', 2);
        $this->assertDatabaseCount('release_tracklist', 2);
    }

    public function test_distribution_snapshot_follows_explicit_track_order_and_preserves_credits(): void
    {
        $disk = Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $release = $this->postJson('/api/v1/releases', [
            'title' => 'An EP', 'release_type' => 'ep',
        ])->assertCreated()->json('id');
        $artist = DB::table('releases')->where('id', $release)->value('artist_id');
        $assets = [];
        foreach (['first', 'second', 'first_mastered', 'second_mastered', 'cover'] as $name) {
            $role = $name === 'cover' ? 'cover' : (str_ends_with($name, '_mastered') ? 'mastered' : 'master');
            $key = 'test/'.$name;
            $disk->put($key, $name);
            $assets[$name] = DB::table('media_assets')->insertGetId([
                'release_id' => $release, 'artist_id' => $artist, 'role' => $role,
                'mime_type' => $role === 'cover' ? 'image/png' : 'audio/wav',
                'object_key' => $key, 'sha256' => hash('sha256', $name), 'rights_consent' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach (['first', 'second'] as $name) {
            $run = DB::table('mastering_runs')->insertGetId([
                'release_id' => $release, 'source_asset_id' => $assets[$name],
                'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $candidate = DB::table('mastering_candidates')->insertGetId([
                'release_id' => $release, 'source_asset_id' => $assets[$name],
                'run_id' => $run, 'asset_id' => $assets[$name.'_mastered'],
                'profile' => 'warm', 'measurements' => '{}',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('mastering_approvals')->insert([
                'release_id' => $release, 'source_asset_id' => $assets[$name],
                'asset_id' => $assets[$name.'_mastered'], 'candidate_id' => $candidate,
                'approved_at' => now(),
            ]);
        }

        $base = '/api/v1/releases/'.$release;
        $this->putJson($base.'/tracklist', ['draft_version' => 1, 'tracks' => [
            ['source_asset_id' => $assets['second'], 'title' => 'Outro',
                'primary_artist' => 'Artist', 'credits' => 'Writer', 'explicit' => true],
            ['source_asset_id' => $assets['first'], 'title' => 'Intro',
                'primary_artist' => 'Artist', 'explicit' => false],
        ]])->assertOk()->assertJsonPath('draft_version', 2);
        $this->getJson($base.'/readiness?cover_asset_id='.$assets['cover'])
            ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('tracks', 2);
        $this->postJson($base.'/distribution', [
            'cover_asset_id' => $assets['cover'], 'artwork_approved' => true,
            'platforms' => ['spotify'],
        ])->assertOk()->assertJsonPath('revisions.0.package.tracks.0.title', 'Outro')
            ->assertJsonPath('revisions.0.package.tracks.0.credits', 'Writer')
            ->assertJsonPath('revisions.0.package.tracks.0.position', 1)
            ->assertJsonPath('revisions.0.package.tracks.1.title', 'Intro')
            ->assertJsonPath('revisions.0.package.tracks.1.position', 2);
        $this->assertDatabaseCount('distribution_revisions', 1);
    }
}
