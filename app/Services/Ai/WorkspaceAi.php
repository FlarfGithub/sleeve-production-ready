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

    public function transcribe(string $path, int $durationMs): array
    {
        $result = app(GroqProvider::class)->transcribe($path);
        $transcript = $this->text('groq', $result);
        $words = [];
        foreach (array_slice(is_array($result['words']) ? $result['words'] : [], 0, 1200) as $entry) {
            $word = $entry['word'] ?? null;
            $start = $entry['start'] ?? null;
            $end = $entry['end'] ?? null;
            if (!is_string($word) || trim($word) === '' || !is_numeric($start) || !is_numeric($end)
                || !is_finite((float) $start) || !is_finite((float) $end) || $start < 0
                || $start * 1000 >= $durationMs || $end <= $start) {
                continue;
            }
            $startMs = (int) round((float) $start * 1000);
            $endMs = (int) round(min($durationMs, (float) $end * 1000));
            if ($endMs <= $startMs) continue;
            $words[] = ['text' => mb_substr(trim($word), 0, 160), 'startMs' => $startMs, 'endMs' => $endMs];
        }

        return $words ? $transcript + ['words' => $words] : $transcript;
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
