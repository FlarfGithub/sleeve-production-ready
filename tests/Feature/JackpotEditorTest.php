<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JackpotEditorTest extends TestCase
{
    use RefreshDatabase;

    private string $base;
    private array $input;

    protected function setUp(): void
    {
        parent::setUp();
        $root = sys_get_temp_dir().'/jackpot-editor-'.bin2hex(random_bytes(8));
        File::makeDirectory($root, 0700);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
        config(['filesystems.disks.local.root' => $root]);
        Storage::forgetDisk('local');
        if (!Process::run(['ffmpeg', '-version'])->successful() || !Process::run(['ffprobe', '-version'])->successful()) {
            $this->markTestSkipped('Requires FFmpeg and FFprobe');
        }
        $this->actingAs(User::factory()->create());
        $release = $this->postJson('/api/v1/releases', ['title' => 'Sleeve', 'release_type' => 'single'])->assertCreated()->json('id');
        $this->base = '/api/v1/releases/'.$release;
        $selections = [];
        foreach (['master.wav' => 'sine=duration=17', 'cover.png' => 'color=red:s=240x240'] as $name => $source) {
            $role = pathinfo($name, PATHINFO_FILENAME);
            $path = Storage::disk('local')->path($name);
            Process::run(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', $source, '-frames:v', '1', '-threads', '1', $path])->throw();
            $id = $this->post($this->base.'/assets', [
                'role' => $role, 'file' => new UploadedFile($path, $name, null, null, true), 'rights_consent' => '1',
            ], ['Accept' => 'application/json'])->assertCreated()->json('asset_id');
            $selections[$role] = ['id' => $id];
        }
        $this->input = ['recipe_type' => 'moving_sleeve', 'asset_selections' => $selections, 'music_cues' => ['chorus_start_ms' => 1250]];
    }

    public function test_private_preview_requires_ownership_and_consent(): void
    {
        $id = $this->input['asset_selections']['cover']['id'];
        $url = $this->base.'/assets/'.$id.'/preview';
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $master = $this->input['asset_selections']['master']['id'];
        $this->get($this->base.'/assets/'.$master.'/preview', ['Range' => 'bytes=0-99'])
            ->assertStatus(206)->assertHeader('Content-Length', '100');
        $owner = request()->user();
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $second = $this->postJson('/api/v1/releases', ['title' => 'Other', 'release_type' => 'single'])->assertCreated()->json('id');
        $this->get("/api/v1/releases/$second/assets/$id/preview")->assertNotFound();
        $this->actingAs($owner);
        DB::table('media_assets')->where('id', $id)->update(['rights_consent' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_automatic_batch_uses_uploaded_broll_and_reuses_the_same_jobs(): void
    {
        $path = Storage::disk('local')->path('clip.mp4');
        Process::run(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=blue:s=320x180:d=4', '-c:v', 'libx264', '-threads', '1', $path])->throw();
        $clip = $this->post($this->base.'/assets', [
            'role' => 'phone_clip', 'file' => new UploadedFile($path, 'clip.mp4', null, null, true), 'rights_consent' => '1',
        ], ['Accept' => 'application/json'])->assertCreated()->json('asset_id');
        $this->get($this->base.'/assets/'.$clip.'/preview')->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $body = ['recipe_type' => 'moving_sleeve', 'mode' => 'automatic'];
        $first = $this->postJson($this->base.'/jackpot', $body)->assertAccepted()->assertJsonCount(3, 'render_jobs')->json();
        $again = $this->postJson($this->base.'/jackpot', $body)->assertAccepted()->json();
        $this->assertSame($first['project_id'], $again['project_id']);
        $this->assertSame(array_column($first['render_jobs'], 'job_id'), array_column($again['render_jobs'], 'job_id'));
        $timeline = json_decode(DB::table('jackpot_timelines')->find($first['timeline_id'])->timeline_data, true);
        $this->assertSame($clip, $timeline['variants'][2]['opening']['assetId']);
        $this->assertDatabaseCount('media_exports', 3);
        foreach ($first['render_jobs'] as $job) $this->get('/api/v1/jobs/'.$job['job_id'].'/export')->assertOk();
        $manual = $this->input;
        $manual['asset_selections']['phone_clip'] = ['id' => $clip];
        \Illuminate\Support\Facades\Queue::fake();
        $job = $this->postJson($this->base.'/jackpot', $manual)->assertAccepted()->assertJsonCount(2, 'render_jobs');
        $timeline = json_decode(DB::table('jackpot_timelines')->find($job->json('timeline_id'))->timeline_data, true);
        $this->assertSame($clip, $timeline['variants'][1]['opening']['assetId']);
    }

    public function test_automatic_batch_falls_back_to_three_cover_openings_without_footage(): void
    {
        Queue::fake();
        $result = $this->postJson($this->base.'/jackpot', ['recipe_type' => 'moving_sleeve', 'mode' => 'automatic'])
            ->assertAccepted()->assertJsonCount(3, 'render_jobs');
        $timeline = json_decode(DB::table('jackpot_timelines')->find($result->json('timeline_id'))->timeline_data, true);
        $this->assertSame(['push_in', 'pull_back', 'framed'], array_column(array_column($timeline['variants'], 'opening'), 'effect'));
        $this->assertSame([$this->input['asset_selections']['cover']['id']], array_values(array_unique(array_column(array_column($timeline['variants'], 'opening'), 'assetId'))));
    }

    public function test_invalid_design_does_not_queue(): void
    {
        Queue::fake();
        foreach ([['layout' => 'other'], ['zoom' => 141], ['palette' => 'other'], ['filter' => 'crop']] as $bad) {
            $this->postJson($this->base.'/jackpot', $this->input + ['design' => $bad + ['layout' => 'fit', 'palette' => 'ink', 'zoom' => 100]])->assertUnprocessable();
        }
        Queue::assertNothingPushed();
    }

    public function test_design_reaches_both_rendered_videos(): void
    {
        $design = ['layout' => 'inset', 'zoom' => 110, 'palette' => 'mint'];
        $result = $this->postJson($this->base.'/jackpot', $this->input + ['design' => $design])->assertAccepted();
        $timeline = json_decode(DB::table('jackpot_timelines')->find($result->json('timeline_id'))->timeline_data, true);
        $this->assertSame(1250, $timeline['audio']['sourceInMs']);
        $this->assertEquals($design, $timeline['design'] ?? null);
        $this->assertDatabaseCount('media_exports', 2);
        $frames = [];
        foreach (DB::table('media_exports')->orderBy('variant_id')->get() as $export) {
            $path = Storage::disk('local')->path($export->export_url);
            foreach ([0, 4, 11] as $time) {
                $frames[$time][] = Process::run(['ffmpeg', '-v', 'error', '-ss', (string) $time, '-i', $path,
                    '-vf', 'scale=108:192', '-frames:v', '1', '-pix_fmt', 'rgb24', '-f', 'rawvideo', '-'])->throw()->output();
            }
        }
        $this->assertNotSame(...$frames[0]);
        $this->assertSame(...$frames[4]);
        $this->assertNotSame($frames[4][0], $frames[11][0]);
        // Mint matte, then the red square. With 80% inset and 110% zoom its left edge is at x=6.48.
        $row = substr($frames[0][0], 96 * 108 * 3);
        $this->assertGreaterThan(190, ord($row[4 * 3 + 1]));
        $this->assertLessThan(40, ord($row[9 * 3 + 1]));
    }
}