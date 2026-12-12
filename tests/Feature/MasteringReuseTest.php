<?php

namespace Tests\Feature;

use App\Jobs\GenerateMasteringCandidates;
use App\Models\User;
use App\Services\Media\MasteringPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class MasteringReuseTest extends TestCase
{
    use RefreshDatabase;

    public function test_mastering_reuses_pending_and_completed_runs_and_resumes_partial_work(): void
    {
        if (!Process::run(['ffmpeg', '-version'])->successful() || !Process::run(['ffprobe', '-version'])->successful()) {
            $this->markTestSkipped('FFmpeg and FFprobe required.');
        }

        $disk = Storage::fake('local');
        Queue::fake();
        $this->actingAs(User::factory()->create());
        $release = $this->postJson('/api/v1/releases', ['title' => 'Listening test', 'release_type' => 'single'])
            ->assertCreated()->json('id');
        $track = $disk->path('fixture.wav');
        $this->assertTrue(Process::run([
            'ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=16', '-y', $track,
        ])->successful());
        $base = '/api/v1/releases/'.$release;
        $asset = $this->post($base.'/assets', [
            'file' => new UploadedFile($track, 'fixture.wav', test: true),
            'role' => 'master', 'rights_consent' => true,
        ], ['Accept' => 'application/json'])->assertCreated()->json('asset_id');
        $input = ['source_asset_id' => $asset];

        $run = $this->postJson($base.'/mastering', $input)->assertAccepted()->json('run_id');
        $this->postJson($base.'/mastering', $input)->assertAccepted()->assertJsonPath('run_id', $run);
        Queue::assertPushed(GenerateMasteringCandidates::class, 1);

        $pipeline = app(MasteringPipeline::class);
        (new GenerateMasteringCandidates($run))->handle($pipeline);
        $reference = DB::table('mastering_candidates')->where('run_id', $run)->where('profile', 'reference')->first();
        $warm = DB::table('mastering_candidates')->where('run_id', $run)->where('profile', 'warm')->first();
        $this->postJson($base.'/mastering/approve', ['candidate_id' => $warm->id])
            ->assertOk()->assertJsonPath('approvals.0.candidate_id', $warm->id);
        $this->postJson($base.'/mastering', $input)->assertOk()
            ->assertJsonPath('run_id', $run)->assertJsonCount(3, 'candidates')
            ->assertJsonPath('approvals.0.candidate_id', $warm->id);
        Queue::assertPushed(GenerateMasteringCandidates::class, 1);

        $clear = DB::table('mastering_candidates')->where('run_id', $run)->where('profile', 'clear')->first();
        $disk->delete(DB::table('media_assets')->where('id', $clear->asset_id)->value('object_key'));
        DB::table('mastering_candidates')->where('id', $clear->id)->delete();
        DB::table('media_assets')->where('id', $clear->asset_id)->delete();
        DB::table('mastering_runs')->where('id', $run)->update(['status' => 'failed']);
        $this->postJson($base.'/mastering', $input)->assertAccepted()->assertJsonPath('run_id', $run);
        Queue::assertPushed(GenerateMasteringCandidates::class, 2);
        (new GenerateMasteringCandidates($run))->handle($pipeline);

        $this->assertDatabaseCount('mastering_runs', 1);
        $this->assertDatabaseCount('mastering_candidates', 3);
        $this->assertDatabaseCount('media_assets', 4);
        $this->assertDatabaseHas('mastering_candidates', ['id' => $reference->id, 'asset_id' => $reference->asset_id]);
        $this->assertDatabaseHas('mastering_candidates', ['id' => $warm->id, 'asset_id' => $warm->asset_id]);
        $this->assertDatabaseHas('mastering_approvals', ['candidate_id' => $warm->id]);

        $disk->delete(DB::table('media_assets')->where('id', $reference->asset_id)->value('object_key'));
        $repairRun = $this->postJson($base.'/mastering', $input)->assertAccepted()->json('run_id');
        $this->assertNotSame($run, $repairRun);
        $this->assertDatabaseHas('mastering_approvals', ['candidate_id' => $warm->id]);
        Queue::assertPushed(GenerateMasteringCandidates::class, 3);
    }
}
