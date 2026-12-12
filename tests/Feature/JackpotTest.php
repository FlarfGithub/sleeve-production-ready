<?php

namespace Tests\Feature;

use App\Jobs\RenderVariantJob;
use App\Services\Jackpot\VideoRenderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class JackpotTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;
    private string $dir;
    private const RELEASE = '/api/demo/v1/releases/1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/jackpot-'.bin2hex(random_bytes(8));
        mkdir($this->dir, 0700);
        config(['filesystems.disks.local.root' => $this->dir.'/private']);
        Storage::forgetDisk('local');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function ffmpeg(array $args): string
    {
        $finder = new ExecutableFinder;
        if (!$finder->find('ffmpeg') || !$finder->find('ffprobe')) {
            $this->markTestSkipped('Requires FFmpeg and ffprobe');
        }
        return (new Process(['ffmpeg', '-v', 'error', '-y', ...$args]))->mustRun()->getOutput();
    }

    private function upload(string $role, string $path, string $consent = '1')
    {
        return $this->post(self::RELEASE.'/assets', [
            'file' => new UploadedFile($path, basename($path), null, null, true),
            'role' => $role, 'rights_consent' => $consent,
        ], ['Accept' => 'application/json']);
    }

    private function inputs(bool $video = false): array
    {
        $cover = $this->dir.'/cover.png';
        $this->ffmpeg(['-f', 'lavfi', '-i', 'color=red:s=120x120', '-frames:v', '1', $cover]);
        $assets = [
            'master' => ['id' => $this->upload('master', base_path('resources/js/demo.mp3'))->assertCreated()->json('asset_id')],
            'cover' => ['id' => $this->upload('cover', $cover)->assertCreated()->json('asset_id')],
        ];
        if ($video) {
            $clip = $this->dir.'/clip.mp4';
            $this->ffmpeg(['-f', 'lavfi', '-i', 'testsrc2=s=90x160:r=24:d=16', '-c:v', 'libx264', $clip]);
            $assets['music_video'] = ['id' => $this->upload('music_video', $clip)->assertCreated()->json('asset_id')];
        }
        return ['recipe_type' => $video ? 'music_video_ab' : 'moving_sleeve', 'asset_selections' => $assets];
    }

    public function test_consent_and_signed_private_assets(): void
    {
        $path = base_path('resources/js/demo.mp3');
        $this->upload('master', $path, '0')->assertUnprocessable();
        $this->assertDatabaseCount('media_assets', 0);
        $this->ffmpeg(['-version']);
        $url = $this->upload('master', $path, 'true')->assertCreated()->json('url');
        $this->upload('master', $path)->assertOk()->assertJsonPath('existed', true);
        $this->upload('cover', $path)->assertUnprocessable();
        $this->get($url)->assertOk();
        $this->get(parse_url($url, PHP_URL_PATH))->assertForbidden();
        $this->travel(1)->hour();
        $this->get($url)->assertForbidden();
        $this->get($this->getJson(self::RELEASE.'/assets')->json('assets.0.url'))->assertOk();
    }

    public function test_demo_has_explicit_consent_and_video_selection(): void
    {
        $this->get('/jackpot-demo')->assertOk()->assertSee('id="rightsConsent"', false)
            ->assertSee('id="videoAssetId"', false)->assertSee('response.ok', false)
            ->assertSee('music_video')->assertSee('<video controls', false);
    }

    public function test_truncated_audio_cannot_publish_an_export(): void
    {
        $input = $this->inputs();
        $key = DB::table('media_assets')->where('role', 'master')->value('object_key');
        // Simulate a truncated file after successful ingest, retaining the original metadata.
        $this->ffmpeg(['-f', 'lavfi', '-i', 'sine=d=1', Storage::disk('local')->path($key)]);
        $result = $this->postJson(self::RELEASE.'/jackpot', $input)->assertAccepted()->json();
        $this->getJson('/api/demo/v1/jackpot/'.$result['project_id'])->assertJsonPath('status', 'failed');
        $this->assertDatabaseCount('media_exports', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('exports'));
    }

    public function test_sleeve_render(): void
    {
        $this->checkPair($this->inputs());
    }

    public function test_video_render(): void
    {
        $this->checkPair($this->inputs(true));
    }

    private function checkPair(array $input): void
    {
        $result = $this->postJson(self::RELEASE.'/jackpot', $input)->assertAccepted()->json();
        $project = '/api/demo/v1/jackpot/'.$result['project_id'];
        $hashes = [];
        foreach (DB::table('media_exports')->orderBy('variant_id')->get() as $export) {
            $path = Storage::disk('local')->path($export->export_url);
            $probe = (new Process(['ffprobe', '-v', 'error', '-show_streams', '-of', 'json', $path]))->mustRun();
            $streams = array_column(json_decode($probe->getOutput(), true)['streams'], null, 'codec_type');
            $video = $streams['video'];
            $this->assertSame(15.0, (float) $video['duration']);
            $this->assertSame('450', $video['nb_frames']);
            $this->assertSame([1080, 1920, '30/1', 'h264'], [$video['width'], $video['height'], $video['avg_frame_rate'], $video['codec_name']]);
            $this->assertSame('aac', $streams['audio']['codec_name']);
            $this->assertEqualsWithDelta(15, $streams['audio']['duration'], 0.03);
            $this->assertSame(15000, $export->duration_ms);
            foreach (['opening' => ['-t', '3', '-an'], 'body' => ['-ss', '3', '-an'], 'audio' => ['-vn']] as $key => $args) {
                $hashes[$key][] = $this->ffmpeg(['-i', $path, ...$args, '-f', 'hash', '-']);
            }
        }
        $this->assertDatabaseCount('media_exports', 2);
        $this->assertNotSame(...$hashes['opening']);
        $this->assertSame(...$hashes['body']);
        $this->assertSame(...$hashes['audio']);
        $data = $this->getJson($project)->assertJsonPath('status', 'ready')->json();
        $this->get($data['variants'][0]['export_url'])->assertOk();
        $this->get($data['variants'][0]['poster_url'])->assertOk();
        $jobId = $result['render_jobs'][0]['job_id'];
        $this->get($this->getJson('/api/demo/v1/jobs/'.$jobId)->json('export.url'))->assertOk();
        $this->postJson($project.'/variants/A/render')->assertOk()->assertJsonPath('job_id', $jobId);
        $this->postJson(self::RELEASE.'/jackpot', $input)->assertAccepted()->assertJsonPath('project_id', $result['project_id']);
        $this->assertDatabaseCount('media_exports', 2);
    }

    public function test_invalid_selections_and_insufficient_time_do_not_queue(): void
    {
        Queue::fake();
        $input = $this->inputs();
        $this->postJson(self::RELEASE.'/jackpot', $input + ['music_cues' => ['chorus_start_ms' => 38000]])->assertUnprocessable();
        $bad = $input;
        $bad['asset_selections']['cover'] = $bad['asset_selections']['master'];
        $this->postJson(self::RELEASE.'/jackpot', $bad)->assertUnprocessable();
        DB::table('media_assets')->where('role', 'master')->update(['duration_ms' => 14999]);
        $this->postJson(self::RELEASE.'/jackpot', $input)->assertUnprocessable();
        $this->assertDatabaseCount('jackpot_projects', 0);
        Queue::assertNothingPushed();
    }

    public function test_failed_job_retries_in_place_and_duplicate_dispatch_is_harmless(): void
    {
        Queue::fake();
        $result = $this->postJson(self::RELEASE.'/jackpot', $this->inputs())->assertAccepted()->json();
        $project = '/api/demo/v1/jackpot/'.$result['project_id'];
        $retry = $project.'/variants/A/render';
        $id = $result['render_jobs'][0]['job_id'];
        $this->postJson($retry)->assertAccepted()->assertJsonPath('job_id', $id);
        $this->postJson($project.'/variants/C/render')->assertNotFound();
        Queue::assertPushed(RenderVariantJob::class, 2);
        [$a, $b] = Queue::pushed(RenderVariantJob::class)->all();
        $a->failed(new \RuntimeException('failed'));
        $renderer = $this->mock(VideoRenderService::class);
        $renderer->expects('renderVariant')->twice()->andReturn(['export_url' => 'video.mp4', 'duration_ms' => 15000]);
        $b->handle($renderer);
        $b->handle($renderer);
        $this->getJson($project)->assertJsonPath('status', 'failed');
        $this->postJson($retry)->assertAccepted()->assertJsonPath('job_id', $id);
        Queue::assertPushed(RenderVariantJob::class, 3);
        $this->getJson($project)->assertJsonPath('status', 'analyzing');
        Queue::pushed(RenderVariantJob::class)->last()->handle($renderer);
        $this->getJson($project)->assertJsonPath('status', 'ready');
        $this->assertDatabaseCount('render_jobs', 2);
        $this->assertDatabaseCount('media_exports', 2);
        $this->assertDatabaseHas('render_jobs', ['id' => $id, 'status' => 'completed', 'error_message' => null]);
    }
}
