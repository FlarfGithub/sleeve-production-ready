<?php

namespace Tests\Feature;

use App\Jobs\MasterAlbumTrack;
use App\Models\AlbumTrack;
use App\Models\User;
use App\Services\Media\MasteringPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AlbumMasteringTest extends TestCase
{
    use RefreshDatabase;

    private string $album;
    private User $owner;
    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs($this->owner = User::factory()->create());
        $base = '/api/workspace/albums';
        $this->id = $this->postJson($base, [
            'title' => 'Test', 'artist' => 'Echo', 'release_type' => 'single', 'release_date' => '2028-01-01',
        ])->assertCreated()->json('id');
        $this->album = "$base/$this->id";
        $this->postJson("$this->album/cover", ['cover' => UploadedFile::fake()->image('art.jpg', 360, 360)])->assertOk();
    }

    private function audio(string $signal = 'sine=frequency=440:duration=16', string $format = 'wav'): UploadedFile
    {
        $audio = UploadedFile::fake()->create('test.wav');
        Process::run([config('media.ffmpeg'), '-v', 'error', '-f', 'lavfi', '-i', $signal, '-f', $format, '-y', $audio->path()])->throw();
        return UploadedFile::fake()->createWithContent("test.$format", file_get_contents($audio->path()));
    }

    public function test_master_is_verified_selectable_private_and_imported_without_a_second_render(): void
    {
        $file = $this->audio();
        $hash = hash_file('sha256', $file->path());
        $this->postJson("$this->album/tracks", ['title'=>'Echo', 'audio'=>$file, 'auto_master'=>true])->assertCreated();
        $item = AlbumTrack::sole();
        $this->assertSame('completed', $item->master_status);
        $disk = Storage::disk('local');
        $this->assertSame($hash, hash_file('sha256', $disk->path($item->audio_path)));
        $output = $disk->path($item->master_path);
        $this->assertNotSame($hash, hash_file('sha256', $output));
        $this->assertEqualsWithDelta(-14, $item->master_metrics['output_lufs'], 0.25);
        $this->assertLessThanOrEqual(-1, $item->master_metrics['output_true_peak_db']);
        $stream = Process::run([config('media.ffprobe'), '-v', 'error', '-show_entries',
            'stream=channels,sample_rate,codec_name,duration', '-of', 'json', $output])->throw()->output();
        $data = json_decode($stream, true)['streams'][0];
        $this->assertSame('pcm_s24le', $data['codec_name']);
        $this->assertSame('48000', $data['sample_rate']);
        $this->assertSame(2, $data['channels']);
        $this->assertEqualsWithDelta(16, $data['duration'], 0.001);
        $track = "$this->album/tracks/$item->id";
        $this->actingAs(User::factory()->create())->getJson("$track/audio?version=master")->assertNotFound();
        $this->postJson("$track/mastering", ['action'=>'original'])->assertNotFound();
        $this->actingAs($this->owner)->getJson($this->album)->assertJsonMissingPath('tracks.0.master_path')
            ->assertJsonMissingPath('tracks.0.master_attempt')->assertJsonPath('tracks.0.use_master', true);
        $this->getJson("$track/waveform?version=master")->assertOk();
        $this->getJson("$track/audio")->assertOk()->assertHeader('Content-Length', (string) filesize($output));
        $approve = ['rights_consent'=>true];
        $this->postJson("$this->album/ready", $approve)->assertOk();
        $this->postJson("$track/mastering", ['action'=>'original'])->assertJsonPath('status','draft')->assertJsonPath('tracks.0.use_master',false);
        $this->getJson("$track/audio")->assertOk()->assertHeader('Content-Length', (string) filesize($file->path()));
        $this->postJson("$track/mastering", ['action'=>'master'])->assertOk();
        $this->postJson("$this->album/ready", $approve)->assertOk();
        $release = $this->postJson('/api/v1/releases', ['title'=>'Song', 'release_type'=>'single'])->assertCreated()->json('id');
        $base = "/api/v1/releases/$release";
        $import = $approve + ['album_id'=>$this->id,'track_id'=>$item->id];
        $ids = $this->postJson("$base/album-track", $import)->assertOk()->json();
        $this->postJson("$base/album-track", $import)->assertExactJson($ids);
        $this->assertDatabaseHas('media_assets', ['id'=>$ids['master_id'], 'sha256'=>hash_file('sha256',$output)]);
        $this->deleteJson($this->album)->assertNoContent();
        $disk->assertMissing($item->audioFiles());
        $candidate = $this->postJson("$base/mastering", ['source_asset_id'=>$ids['master_id']])->assertOk()
            ->assertJsonCount(1,'runs')->assertJsonCount(0,'approvals')->assertJsonPath('candidates.0.profile','automatic')->json('candidates.0.id');
        $this->postJson("$base/mastering/approve", ['candidate_id'=>$candidate])->assertOk()->assertJsonCount(1,'approvals');
    }

    public function test_off_and_cancel_do_not_run_or_duplicate_work(): void
    {
        Queue::fake();
        $file = $this->audio();
        $body = ['title'=>'Song','audio'=>$file];
        $url = "$this->album/tracks";
        $id = $this->postJson($url, $body)->assertCreated()->assertJsonPath('tracks.0.master_status', 'off')->json('tracks.0.id');
        Queue::assertNothingPushed();
        $this->deleteJson("$url/$id")->assertOk();
        $body += ['auto_master'=>true,'upload_id'=>(string) Str::uuid()];
        $id = $this->postJson($url, $body)->assertCreated()->json('tracks.0.id');
        $this->postJson($url, $body)->assertOk()->assertJsonCount(1,'tracks');
        Queue::assertPushed(MasterAlbumTrack::class, 1);
        $this->postJson("$this->album/ready", ['rights_consent'=>true])->assertUnprocessable();
        $this->postJson("$url/$id/mastering", ['action'=>'original'])->assertOk();
        $this->postJson("$this->album/ready", ['rights_consent'=>true])->assertOk();
        $job = Queue::pushed(MasterAlbumTrack::class)->first();
        $job->handle(new MasteringPipeline());
        $this->getJson($this->album)->assertJsonPath('status','ready')->assertJsonPath('tracks.0.use_master',false);
        $this->deleteJson("$url/$id")->assertOk();
        $job->handle(new MasteringPipeline());
        $this->assertDatabaseCount('album_tracks', 0);
    }

    public function test_binary_mp3_and_flac_uploads_reduce_loud_material_without_limiting(): void
    {
        $url = "$this->album/tracks";
        foreach (['mp3', 'flac'] as $format) {
            $file = $this->audio('aevalsrc=0.8*sin(2*PI*300*t):d=4', $format);
            $headers = ['CONTENT_TYPE'=>'application/octet-stream', 'HTTP_X_UPLOAD_ID'=>(string) Str::uuid(),
                'HTTP_X_AUTO_MASTER'=>'1', 'HTTP_X_TRACK_TITLE'=>'Mix', 'HTTP_ACCEPT'=>'application/json'];
            $this->call('PUT', $url, [], [], [], $headers, file_get_contents($file->path()))->assertCreated();
            $item = AlbumTrack::sole();
            $this->assertSame('completed', $item->master_status);
            $this->assertFalse($item->master_metrics['limited']);
            $this->assertLessThan(0, $item->master_metrics['gain_db']);
            $this->assertEqualsWithDelta(-14, $item->master_metrics['output_lufs'], 0.3);
            $this->deleteJson("$url/$item->id")->assertOk();
        }
    }

    public function test_transient_heavy_mix_limits_peaks_and_preserves_timing(): void
    {
        $file = $this->audio("aevalsrc=0.03*sin(2*PI*440*t)+if(lt(mod(t\\,1)\\,0.002)\\,0.93*sin(2*PI*1000*t)\\,0):d=5");
        $this->postJson("$this->album/tracks", ['audio'=>$file,'auto_master'=>true,'title'=>'Transient'])->assertCreated();
        $item = AlbumTrack::sole();
        $this->assertSame('completed', $item->master_status);
        $this->assertTrue($item->master_metrics['limited']);
        $this->assertLessThanOrEqual(-1, $item->master_metrics['output_true_peak_db']);
        $this->assertLessThan(-15, $item->master_metrics['output_lufs']);
        $this->assertLessThanOrEqual(3.0, $item->master_metrics['gain_db'] + $item->master_metrics['input_true_peak_db'] + 1.35);
        $this->deleteJson("$this->album/tracks/$item->id")->assertOk();
        Storage::disk('local')->assertMissing($item->audioFiles());
    }

    public function test_silence_preserves_original_and_can_retry_or_skip(): void
    {
        $file = $this->audio('anullsrc=d=2');
        $url = "$this->album/tracks";
        $id = $this->postJson($url, ['audio'=>$file,'auto_master'=>true,'title'=>'Silence'])->assertCreated()->json('tracks.0.id');
        $this->getJson($this->album)->assertJsonPath('tracks.0.master_status','failed');
        $this->getJson("$url/$id/audio?version=original")->assertOk();
        $this->getJson("$url/$id/audio?version=master")->assertNotFound();
        $attempt = AlbumTrack::sole()->master_attempt;
        $this->postJson("$url/$id/mastering", ['action'=>'retry'])->assertOk();
        $this->assertNotSame($attempt, AlbumTrack::sole()->master_attempt);
        $this->postJson("$url/$id/mastering", ['action'=>'original'])->assertJsonPath('tracks.0.master_status','off');
        $this->postJson("$this->album/ready", ['rights_consent'=>true])->assertOk();
    }
}
