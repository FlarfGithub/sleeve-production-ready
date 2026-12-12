<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorkspaceAiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'sleeve-ai.mode' => 'mock', 'sleeve-ai.workspace_providers' => ['gemini', 'groq', 'fal'],
            'services.gemini.api_key' => 'test-only', 'services.groq.api_key' => 'test-only',
            'sleeve-ai.fal.key' => 'test-only',
        ]);
    }

    private function release(): string
    {
        $id = $this->postJson('/api/v1/releases', ['title' => 'Private title', 'release_type' => 'ep'])
            ->assertCreated()->json('id');

        return "/api/v1/releases/{$id}/ai";
    }

    public function test_only_verified_owner_can_see_actions_and_mock_never_calls_providers(): void
    {
        Http::fake();
        $this->getJson('/api/v1/releases/1/ai')->assertUnauthorized();
        $this->actingAs(User::factory()->unverified()->create())->getJson('/api/v1/releases/1/ai')->assertForbidden();
        $this->actingAs(User::factory()->create());
        $path = $this->release();
        $this->getJson($path)->assertExactJson(['mode' => 'mock', 'actions' => [
            'brief' => true, 'cover-draft' => true, 'transcribe' => true,
        ]]);
        foreach (['brief', 'cover-draft'] as $action) {
            $this->postJson($path.'/'.$action, ['prompt' => 'Blue night'])
                ->assertExactJson(['provider' => 'mock', 'status' => 'COMPLETED']);
        }
        $this->actingAs(User::factory()->create())->getJson($path)->assertNotFound();
        $this->postJson($path.'/brief', ['prompt' => 'hello'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_live_actions_need_both_operator_enablement_and_artist_consent(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create());
        $path = $this->release();
        config(['sleeve-ai.mode' => 'fal', 'sleeve-ai.workspace_providers' => ['gemini', 'fal'], 'services.gemini.api_key' => null]);
        $this->getJson($path)->assertExactJson(['mode' => 'live', 'actions' => [
            'brief' => false, 'cover-draft' => true, 'transcribe' => false,
        ]]);
        $data = ['prompt' => 'Blue night', 'consent' => true];
        $this->postJson($path.'/brief', $data)->assertStatus(503);
        $this->postJson($path.'/transcribe', $data)->assertStatus(503);
        $this->postJson($path.'/cover-draft', ['prompt' => 'Blue night'])->assertUnprocessable();
        $this->postJson($path.'/cover-draft', ['consent' => true, 'prompt' => str_repeat('a', 2001)])->assertUnprocessable();
        $this->postJson($path.'/plan', $data)->assertNotFound();
        config(['sleeve-ai.mode' => 'unknown']);
        $this->postJson($path.'/cover-draft', $data)->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_gemini_receives_only_explicit_notes_and_no_provider_errors_leak(): void
    {
        $this->actingAs(User::factory()->create());
        $path = $this->release().'/brief';
        config(['sleeve-ai.mode' => 'fal', 'services.gemini.model' => 'test-model']);
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/test-model:generateContent';
        Http::fake([$url => Http::sequence()
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'Launch copy']]]]]])
            ->push(['private' => 'provider detail'], 429)]);
        $input = ['prompt' => 'Midnight synths', 'title' => 'unapproved', 'asset_id' => 42];
        $this->postJson($path.'?consent=1', $input)->assertUnprocessable();
        $this->postJson($path, $input + ['consent' => true])->assertExactJson([
            'provider' => 'gemini', 'status' => 'COMPLETED', 'text' => 'Launch copy',
        ]);
        Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'test-only')
            && str_contains($request->body(), 'Midnight synths') && ! str_contains($request->body(), 'Private title')
            && ! str_contains($request->body(), 'unapproved') && ! str_contains($request->body(), 'asset_id')
            && $request['generationConfig']['maxOutputTokens'] === 1500);
        $this->postJson($path, $input + ['consent' => true])->assertStatus(502)
            ->assertExactJson(['message' => 'AI request failed.']);
        Http::assertSentCount(2);
    }

    public function test_gemini_combines_visible_parts_and_rejects_truncated_or_blocked_output(): void
    {
        $this->actingAs(User::factory()->create());
        $path = $this->release().'/brief';
        config(['sleeve-ai.mode' => 'fal']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[
                ['thought'=>true,'text'=>'internal reasoning'], ['text'=>'Brief. '], ['text'=>'Two captions.'],
            ]]]]])
            ->push(['candidates'=>[['finishReason'=>'MAX_TOKENS','content'=>['parts'=>[['text'=>'Incomplete']]]]]])
            ->push(['candidates'=>[['finishReason'=>'SAFETY','content'=>['parts'=>[['text'=>'Blocked']]]]]])]);
        $data = ['prompt'=>'Only these release notes', 'consent'=>true];
        $this->postJson($path, $data)->assertExactJson(['provider'=>'gemini','status'=>'COMPLETED','text'=>'Brief. Two captions.']);
        $this->postJson($path, $data)->assertStatus(502)->assertExactJson(['message'=>'AI request failed.']);
        $this->postJson($path, $data)->assertStatus(502)->assertExactJson(['message'=>'AI request failed.']);
        Http::assertSentCount(3);
    }

    public function test_transcription_requires_a_short_local_clip_and_hides_original_filename(): void
    {
        $this->actingAs(User::factory()->create());
        $path = $this->release().'/transcribe';
        Http::fake(['https://api.groq.com/openai/v1/audio/transcriptions' => Http::response([
            'text' => 'Salut, lume!',
            'words' => [
                'private',
                ['word' => ' Salut, ', 'start' => 0.125, 'end' => 0.5, 'internal' => 'hidden'],
                ['word' => 'lume!', 'start' => 0.55, 'end' => 1.01],
                ['word' => 'invalid', 'start' => 1.2, 'end' => 2],
            ],
        ])]);
        $clip = function (int $seconds = 1) {
            $size = 16000 * $seconds;
            $wav = 'RIFF'.pack('V', 36 + $size).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', $size).str_repeat("\0", $size);

            return UploadedFile::fake()->createWithContent('private.wav', $wav);
        };
        $this->postJson($path, ['audio' => $clip()])->assertJsonPath('provider', 'mock');
        config(['sleeve-ai.mode' => 'fal']);
        $this->postJson($path, ['audio' => $clip()])->assertUnprocessable();
        $this->postJson($path, ['consent' => true, 'audio' => 'https://example.test/file.mp3'])->assertUnprocessable();
        $this->postJson($path, ['consent' => true, 'audio' => $clip(61)])->assertUnprocessable();
        Http::assertNothingSent();
        $this->postJson($path, ['consent' => true, 'audio' => $clip(), 'prompt' => 'unapproved'])->assertExactJson([
            'provider' => 'groq', 'status' => 'COMPLETED', 'text' => 'Salut, lume!',
            'words' => [
                ['text' => 'Salut,', 'startMs' => 125, 'endMs' => 500],
                ['text' => 'lume!', 'startMs' => 550, 'endMs' => 1000],
            ],
        ]);
        Http::assertSent(fn ($request) => $request->isMultipart() && $request->hasFile('file', null, 'clip.wav')
            && $request->hasHeader('Authorization', 'Bearer test-only') && ! str_contains($request->body(), 'private.wav')
            && ! str_contains($request->body(), 'unapproved') && str_contains($request->body(), 'timestamp_granularities[]'));
        Http::assertSentCount(1);
    }

    public function test_album_design_selects_a_valid_template_before_queueing_one_background(): void
    {
        $this->actingAs(User::factory()->create());
        $id = $this->postJson('/api/workspace/albums', ['title' => 'Private title', 'artist' => 'Private artist'])->json('id');
        $path = "/api/workspace/albums/$id/ai";
        $job = '764cabcf-b745-4b3e-ae38-1200304cf45b';
        $reply = fn ($genre) => ['candidates' => [['content' => ['parts' => [['text' => json_encode([
            'genre' => $genre, 'direction' => 'Brutalist', 'image' => 'A fractured landscape',
        ])]]]]]];
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()->push($reply('Unknown'))->push($reply('Experimental')),
            'https://queue.fal.run/fal-ai/flux/schnell' => Http::response(['request_id' => $job]),
        ]);
        $request = ['prompt' => 'Glitch skyline'];
        $this->postJson("$path/cover-design", $request)->assertJsonPath('provider', 'mock');
        config(['sleeve-ai.mode' => 'fal', 'sleeve-ai.workspace_providers' => ['fal']]);
        $this->postJson("$path/cover-design", $request)->assertStatus(503);
        config(['sleeve-ai.workspace_providers' => ['gemini','fal']]);
        $this->postJson("$path/cover-design", ['prompt' => ''])->assertUnprocessable();
        Http::assertNothingSent();
        $this->postJson("$path/cover-design", $request)->assertStatus(502);
        Http::assertSentCount(1);
        $this->postJson("$path/cover-design", $request)->assertJsonPath('templateId', '10-7')->assertJsonPath('requestId', $job);
        $this->getJson($path)->assertJsonPath('templateId', '10-7')->assertJsonPath('coverId', $job);
        Http::assertSent(fn ($r) => str_contains($r->body(), 'Glitch skyline') && !str_contains($r->body(), 'Private'));
        Http::assertSent(fn ($r) => str_contains($r['prompt'] ?? '', 'A fractured landscape') && !str_contains($r->body(), 'Private'));
        $this->actingAs(User::factory()->create())->postJson("$path/cover-design", $request)->assertNotFound();
        Http::assertSentCount(3);
    }

    public function test_album_cover_job_accepts_direct_requests_and_keeps_status_separate_from_release(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $release = $this->release();
        $id = $this->postJson('/api/workspace/albums', ['title'=>'Test', 'artist'=>'Artist'])->assertCreated()->json('id');
        $album = "/api/workspace/albums/$id/ai";
        $job = '764cabcf-b745-4b3e-ae38-1200304cf45b';
        $queue = 'https://queue.fal.run/fal-ai/flux';
        config(['sleeve-ai.mode'=>'fal']);
        Http::fake([
            "$queue/schnell" => Http::response(['request_id' => $job]),
            "$queue/requests/$job/status" => Http::sequence()->push(['status' => 'IN_PROGRESS'])->push(['status' => 'COMPLETED']),
            "$queue/requests/$job" => Http::response(['images' => [['url' => 'https://v3.fal.media/image.png']]]),
            'https://v3.fal.media/image.png' => Http::response(
                UploadedFile::fake()->image('generated.png', 1000, 1000)->get(), 200, ['Content-Type' => 'image/png']
            ),
        ]);
        $this->postJson("$album/cover-draft", ['prompt' => ''])->assertUnprocessable();
        Http::assertNothingSent();
        $this->postJson("$album/cover-draft", ['prompt' => 'Night ferry'])->assertJsonPath('requestId', $job);
        $this->getJson($album)->assertJsonPath('coverId', $job)->assertJsonPath('coverStatus', 'IN_QUEUE');
        $this->getJson($release)->assertJsonMissingPath('coverId');
        $this->postJson("$release/cover-draft/$job", ['consent' => true])->assertNotFound();
        $this->postJson("$album/cover-draft/$job")->assertJsonPath('status', 'IN_PROGRESS');
        $this->getJson($album)->assertJsonPath('coverStatus', 'IN_PROGRESS');
        $this->postJson("$album/cover-draft/$job")->assertJsonPath('status', 'COMPLETED')->assertJsonMissingPath('url');
        $this->getJson($album)->assertJsonPath('coverStatus', 'COMPLETED');
        $this->get("$album/cover-draft/$job/image")->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson("/api/workspace/albums/$id")->assertJsonPath('has_cover', false);
        $this->actingAs(User::factory()->create())->get("$album/cover-draft/$job/image")->assertNotFound();
        Http::assertSentCount(5);
    }

    public function test_cover_is_checked_by_its_owner_only_with_consent_and_no_external_fetches(): void
    {
        $this->actingAs(User::factory()->create());
        $path = $this->release().'/cover-draft';
        $other = $this->release().'/cover-draft';
        $id = '764cabcf-b745-4b3e-ae38-1200304cf45b';
        $url = 'https://v3.fal.media/files/art.png';
        $root = 'https://queue.fal.run/fal-ai/flux';
        config(['sleeve-ai.mode' => 'fal']);
        Http::fake([
            $root.'/schnell' => Http::response(['request_id' => $id]),
            $root.'/requests/'.$id.'/status' => Http::sequence()->push(['status' => 'IN_PROGRESS'])
                ->push(['status' => 'COMPLETED'])->push(['status' => 'COMPLETED']),
            $root.'/requests/'.$id => Http::sequence()->push(['images' => [['url' => 'https://fal.media.example.test/x']]])
                ->push(['images' => [['url' => $url]], 'private' => 'metadata']),
        ]);
        $consent = ['consent' => true];
        $this->postJson($path, $consent + ['prompt' => 'Blue night', 'num_images' => 100])
            ->assertJsonPath('status', 'IN_QUEUE')->assertJsonPath('requestId', $id);
        Http::assertSent(fn ($r) => $r['prompt'] === 'Blue night' && $r['num_images'] === 1);
        $this->getJson(dirname($path))->assertJsonPath('coverId', $id);
        $this->postJson($other.'/'.$id, $consent)->assertNotFound();
        $this->postJson($path.'/'.$id)->assertUnprocessable();
        Http::assertSentCount(1);
        $this->postJson($path.'/'.$id, $consent)->assertJsonPath('status', 'IN_PROGRESS');
        $this->postJson($path.'/'.$id, $consent)->assertStatus(502);
        $this->postJson($path.'/'.$id, $consent)->assertExactJson([
            'provider' => 'fal', 'status' => 'COMPLETED', 'url' => $url,
        ]);
        Http::assertSentCount(6);
    }
}
