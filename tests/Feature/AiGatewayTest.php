<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiGatewayTest extends TestCase
{
    private const ID = '764cabcf-b745-4b3e-ae38-1200304cf45b';
    private const TOKEN = 'sleeve-test-operator-token-32-characters';

    protected function setUp(): void
    {
        parent::setUp();
        config(['sleeve-ai.mode' => 'mock', 'sleeve-ai.fal.key' => '', 'sleeve-ai.access_token' => self::TOKEN]);
        Http::preventStrayRequests();
    }

    public function test_mock_has_no_external_calls_and_operator_access_is_required(): void
    {
        $this->postJson('/api/ai/cover-draft', ['prompt' => 'A blue sleeve'])->assertForbidden();
        $response = $this->withToken(self::TOKEN)->postJson('/api/ai/cover-draft', ['prompt' => 'A blue sleeve'])
            ->assertAccepted()->assertJsonPath('provider', 'mock');
        $id = $response->json('requestId');
        $this->getJson('/api/ai/cover-draft/'.$id.'/result')
            ->assertOk()->assertJsonPath('provider', 'mock')->assertJsonPath('data.images', []);
        Http::assertNothingSent();
    }

    public function test_live_draft_uses_fal_only_and_correct_parent_queue_path(): void
    {
        config(['sleeve-ai.mode' => 'fal', 'sleeve-ai.fal.key' => 'fake-test-key']);
        Http::fake([
            'https://queue.fal.run/fal-ai/flux/schnell' => Http::response(['request_id' => self::ID]),
            'https://queue.fal.run/fal-ai/flux/requests/'.self::ID.'/status' => Http::response(['status' => 'COMPLETED']),
            'https://queue.fal.run/fal-ai/flux/requests/'.self::ID => Http::response(['images' => [['url' => 'https://v3.fal.media/files/demo.png']]]),
        ]);
        $this->withToken(self::TOKEN)->postJson('/api/ai/cover-draft', ['prompt' => 'A blue sleeve'])->assertUnprocessable();
        $this->postJson('/api/ai/cover-draft', ['prompt' => 'A blue sleeve', 'consent' => true, 'num_images' => 999])
            ->assertAccepted()->assertJsonPath('requestId', self::ID);
        $this->getJson('/api/ai/cover-draft/'.self::ID.'/result')
            ->assertOk()->assertJsonPath('data.images.0.url', 'https://v3.fal.media/files/demo.png');
        Http::assertSent(fn ($request) => $request->url() === 'https://queue.fal.run/fal-ai/flux/schnell'
            && $request->hasHeader('Authorization', 'Key fake-test-key') && $request['num_images'] === 1);
        Http::assertSentCount(3);
    }

    public function test_plan_is_bounded_and_provider_failure_does_not_retry(): void
    {
        config(['sleeve-ai.mode' => 'fal', 'sleeve-ai.fal.key' => 'fake-test-key']);
        Http::fake(['https://queue.fal.run/openrouter/router' => Http::response(['message' => 'secret provider details'], 429)]);
        $this->withToken(self::TOKEN)->postJson('/api/ai/plan', ['prompt' => 'Suggest hooks from this approved release', 'consent' => true, 'max_tokens' => 90000])
            ->assertStatus(502)->assertJsonMissing(['message' => 'secret provider details']);
        Http::assertSent(fn ($request) => $request['max_tokens'] === 1200 && $request['enable_web_search'] === false
            && $request['model'] === 'google/gemini-3.5-flash-lite');
        Http::assertSentCount(1);
    }

    public function test_media_and_request_ids_are_validated_and_live_requires_key(): void
    {
        $this->withToken(self::TOKEN)->postJson('/api/ai/transcribe', ['audio' => 'https://localhost/private.wav'])->assertUnprocessable();
        $this->postJson('/api/ai/unknown', ['prompt' => 'anything'])->assertUnprocessable();
        $this->getJson('/api/ai/cover-draft/not-a-uuid/result')->assertUnprocessable();
        config(['sleeve-ai.mode' => 'fal', 'sleeve-ai.fal.key' => '']);
        $this->postJson('/api/ai/plan', ['prompt' => 'test', 'consent' => true])->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_scribe_uses_word_timestamps_and_provider_queue_root(): void
    {
        if (! is_executable('/usr/bin/ffprobe')) {
            $this->markTestSkipped('ffprobe is required for media validation.');
        }
        config(['sleeve-ai.mode' => 'fal', 'sleeve-ai.fal.key' => 'fake-test-key']);
        $root = 'https://queue.fal.run/fal-ai/elevenlabs';
        Http::fake([
            $root.'/speech-to-text/scribe-v2' => Http::response(['request_id' => self::ID]),
            $root.'/requests/'.self::ID.'/status' => Http::response(['status' => 'COMPLETED']),
            $root.'/requests/'.self::ID => Http::response(['text' => 'Hello', 'words' => [['text' => 'Hello', 'start' => 0.1, 'end' => 0.5, 'type' => 'word']]]),
        ]);
        $audio = 'data:audio/mpeg;base64,'.base64_encode(file_get_contents(base_path('resources/js/demo.mp3')));
        $this->withToken(self::TOKEN)->postJson('/api/ai/transcribe', ['audio' => $audio, 'consent' => true])->assertAccepted();
        $this->getJson('/api/ai/transcribe/'.self::ID.'/result')->assertOk()->assertJsonPath('data.words.0.start', 0.1);
        Http::assertSentCount(3);
    }
}
