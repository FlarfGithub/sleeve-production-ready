<?php

namespace App\Services\Ai;

final class WorkspaceAi
{
    public function cover(string $prompt): array
    {
        return app(FalGateway::class)->submit('cover-draft', ['prompt' => $prompt]);
    }

    public function coverResult(string $id): array
    {
        $job = app(FalGateway::class)->result('cover-draft', $id);
        $result = ['provider' => 'fal', 'status' => $job['status']];
        if ($job['status'] !== 'COMPLETED') {
            return $result;
        }
        $url = $job['data']['images'][0]['url'] ?? null;
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! preg_match('~^https://(?:[a-z0-9-]+\.)*fal\.media/~i', $url)) {
            throw new \RuntimeException('Invalid cover URL.');
        }

        return $result + ['url' => $url];
    }

    public function brief(string $prompt): array
    {
        $instruction = 'Write a short music release creative brief, a tagline and two social captions in the language of the notes. '
            .'Use only these artist notes. Do not invent facts, dates, links or lyrics. Plain text only.';
        $result = app(GeminiProvider::class)->generateContent([[
            'role' => 'user', 'parts' => [['text' => $instruction], ['text' => $prompt]],
        ]], maxTokens: 1500);

        return $this->text('gemini', $result);
    }

    public function transcribe(string $path): array
    {
        return $this->text('groq', app(GroqProvider::class)->transcribe($path));
    }

    private function text(string $provider, array $result): array
    {
        $text = $result['text'] ?? null;
        if (! is_string($text) || trim($text) === '' || mb_strlen($text) > 16000) {
            throw new \RuntimeException('Invalid text output.');
        }

        return ['provider' => $provider, 'status' => 'COMPLETED', 'text' => trim($text)];
    }

    public function options(): array
    {
        $mode = config('sleeve-ai.mode');
        abort_unless(in_array($mode, ['mock', 'fal'], true), 503);
        $mock = $mode === 'mock';
        $enabled = fn (string $provider, string $key) => $mock ||
            (in_array($provider, config('sleeve-ai.workspace_providers', []), true) && filled(config($key)));

        return ['mode' => $mock ? 'mock' : 'live', 'actions' => [
            'brief' => $enabled('gemini', 'services.gemini.api_key'),
            'cover-draft' => $enabled('fal', 'sleeve-ai.fal.key'),
            'transcribe' => $enabled('groq', 'services.groq.api_key'),
        ]];
    }
}
