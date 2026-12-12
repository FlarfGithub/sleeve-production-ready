<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

/** Local presentation assets. Every AI video has a traceable fal queue request. */
final class DemoAiVideo
{
    public const SLOTS = ['A', 'B', 'body'];

    public function submit(string $slot, string $prompt, string $imagePath, bool $replace = false): array
    {
        $this->slot($slot);
        if (config('sleeve-ai.mode') !== 'fal' || ! filled(config('sleeve-ai.fal.key'))) {
            throw new \RuntimeException('Configure SLEEVE_AI_MODE=fal and FAL_KEY before a real AI submission.');
        }
        if (! is_file($imagePath) || ! is_readable($imagePath) || filesize($imagePath) > 3_000_000) {
            throw new \RuntimeException('Use a readable JPG, PNG or WebP under 3 MB.');
        }
        if (DB::table('demo_ai_videos')->where('slot', $slot)->exists() && ! $replace) {
            throw new \RuntimeException('Slot already has a request. Use --replace deliberately to generate it again.');
        }

        $bytes = file_get_contents($imagePath);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new \RuntimeException('Unsupported input image.');
        }
        $submitted = app(FalGateway::class)->submit('demo-video', [
            'image' => 'data:'.$mime.';base64,'.base64_encode($bytes),
            'prompt' => $prompt,
            // Genuine 3s A/B hooks + one uninterrupted 12s generated body.
            'duration' => $slot === 'body' ? '12' : '3',
        ]);
        if ($submitted['provider'] !== 'fal') {
            throw new \RuntimeException('The operation returned mock data; no AI video was generated.');
        }

        DB::table('demo_ai_videos')->updateOrInsert(['slot' => $slot], [
            'provider' => 'fal',
            'model' => config('sleeve-ai.fal.demo_video_model'),
            'request_id' => $submitted['requestId'],
            'prompt' => trim($prompt),
            'source_sha256' => hash('sha256', $bytes),
            'status' => $submitted['status'],
            'video_path' => null,
            'video_sha256' => null,
            'ad_path' => null,
            'ad_body_request_id' => null,
            'generated_at' => null,
            'updated_at' => now(),
        ]);

        // The same body footage must be used for both ads. An updated body invalidates the edits.
        if ($slot === 'body') {
            DB::table('demo_ai_videos')->whereIn('slot', ['A', 'B'])->update([
                'ad_path' => null, 'ad_body_request_id' => null, 'updated_at' => now(),
            ]);
        }

        return ['slot' => $slot] + $submitted;
    }

    public function sync(string $slot): array
    {
        $row = $this->row($slot);
        if ($row->status === 'READY' && $row->video_path && Storage::disk('local')->exists($row->video_path)) {
            return ['slot' => $slot, 'status' => 'READY', 'requestId' => $row->request_id];
        }
        $gateway = app(FalGateway::class);
        $status = $gateway->status('demo-video', $row->request_id);
        if ($status['provider'] !== 'fal') {
            throw new \RuntimeException('Cannot accept a mock result as generated media.');
        }
        if ($status['status'] !== 'COMPLETED') {
            DB::table('demo_ai_videos')->where('slot', $slot)->update(['status' => $status['status'], 'updated_at' => now()]);
            return ['slot' => $slot] + $status;
        }
        $result = $gateway->result('demo-video', $row->request_id);
        $url = data_get($result, 'data.video.url');
        if (! is_string($url)) {
            throw new \RuntimeException('fal returned no generated video.');
        }
        $this->import($slot, $row->request_id, $url);

        return ['slot' => $slot, 'status' => 'READY', 'requestId' => $row->request_id];
    }

    private function import(string $slot, string $requestId, string $url): void
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])
            || ! (preg_match('/(^|\.)fal\.media$/', $host)
                || ($host === 'storage.googleapis.com' && str_starts_with($parts['path'] ?? '', '/falserverless/')))) {
            throw new \RuntimeException('Video host is outside the permitted fal output hosts.');
        }
        $temp = tempnam(sys_get_temp_dir(), 'sleeve-ai-');
        if ($temp === false) {
            throw new \RuntimeException('Cannot stage generated video.');
        }
        try {
            $response = Http::timeout(120)->connectTimeout(10)->withoutRedirecting()->sink($temp)->get($url);
            if (! $response->successful() || ! in_array($response->header('Content-Type'), ['video/mp4', 'application/mp4', 'application/octet-stream'], true)) {
                throw new \RuntimeException('Provider video download failed or returned a non-video response.');
            }
            $size = filesize($temp);
            if (! $size || $size > 40_000_000 || ! in_array((new \finfo(FILEINFO_MIME_TYPE))->file($temp), ['video/mp4', 'application/mp4', 'application/octet-stream'], true)) {
                throw new \RuntimeException('Generated MP4 is empty, oversized or invalid.');
            }
            MediaDuration::check('video', $temp, 16);
            $path = 'demo-ai/'.strtolower($slot).'-'.$requestId.'.mp4';
            $stream = fopen($temp, 'rb');
            try {
                if (! Storage::disk('local')->put($path, $stream)) {
                    throw new \RuntimeException('Could not store generated video privately.');
                }
            } finally {
                fclose($stream);
            }
            DB::table('demo_ai_videos')->where('slot', $slot)->where('request_id', $requestId)->update([
                'video_path' => $path,
                'video_sha256' => hash_file('sha256', $temp),
                'status' => 'READY',
                'generated_at' => now(),
                'updated_at' => now(),
            ]);
        } finally {
            @unlink($temp);
        }
    }

    /** Render A/B from distinct AI intros and one identical AI body, with the demo song. */
    public function renderAds(?string $audioPath = null): array
    {
        $media = [];
        foreach (self::SLOTS as $slot) {
            $row = $this->row($slot);
            if ($row->status !== 'READY' || ! $row->video_path || ! Storage::disk('local')->exists($row->video_path)) {
                throw new \RuntimeException('Submit and sync real fal videos for A, B and body before rendering ads. Missing: '.$slot);
            }
            $media[$slot] = $row;
        }
        $audioPath ??= resource_path('js/demo.mp3');
        if (! is_file($audioPath)) {
            throw new \RuntimeException('The local demo track is unavailable.');
        }
        $disk = Storage::disk('local');
        $disk->makeDirectory('demo-ai');
        $result = [];
        foreach (['A', 'B'] as $slot) {
            $output = 'demo-ai/ad-'.strtolower($slot).'-'.$media[$slot]->request_id.'-'.$media['body']->request_id.'.mp4';
            $path = $disk->path($output);
            $filter = '[0:v]fps=30,scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,setsar=1,trim=duration=3,setpts=PTS-STARTPTS[intro];'
                .'[1:v]fps=30,scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,setsar=1,trim=duration=12,setpts=PTS-STARTPTS[body];'
                .'[intro][body]concat=n=2:v=1:a=0[out]';
            $process = new Process([
                config('media.ffmpeg'), '-hide_banner', '-loglevel', 'error', '-y',
                '-stream_loop', '-1', '-i', $disk->path($media[$slot]->video_path),
                '-stream_loop', '-1', '-i', $disk->path($media['body']->video_path),
                '-stream_loop', '-1', '-i', $audioPath,
                '-filter_complex', $filter, '-map', '[out]', '-map', '2:a:0',
                '-t', '15', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '22', '-r', '30',
                '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-ac', '2', '-b:a', '192k',
                '-movflags', '+faststart', $path,
            ]);
            $process->setTimeout(600);
            $process->run();
            if (! $process->isSuccessful()) {
                @unlink($path);
                throw new \RuntimeException('FFmpeg failed to render '.$slot.': '.substr($process->getErrorOutput(), 0, 500));
            }
            MediaDuration::check('video', $path, 16);
            DB::table('demo_ai_videos')->where('slot', $slot)->update([
                'ad_path' => $output, 'ad_body_request_id' => $media['body']->request_id, 'updated_at' => now(),
            ]);
            $result[$slot] = $output;
        }

        return $result;
    }

    public function catalog(): array
    {
        return DB::table('demo_ai_videos')->where('provider', 'fal')->where('status', 'READY')
            ->whereNotNull('video_path')->orderBy('id')->get()->filter(function ($row) {
                return Storage::disk('local')->exists($row->video_path);
            })->map(function ($row) {
                $hasAd = $row->ad_path && $row->ad_body_request_id
                    && DB::table('demo_ai_videos')->where('slot', 'body')->where('request_id', $row->ad_body_request_id)->exists()
                    && Storage::disk('local')->exists($row->ad_path);
                return [
                    'slot' => $row->slot,
                    'url' => '/demo/ai-videos/'.$row->slot,
                    'adUrl' => $hasAd ? '/demo/ai-ads/'.$row->slot : null,
                    'provider' => $row->provider,
                    'model' => $row->model,
                    'requestId' => $row->request_id,
                    'generatedAt' => $row->generated_at,
                ];
            })->values()->all();
    }

    public function file(string $slot, bool $ad = false)
    {
        $this->slot($slot);
        $row = DB::table('demo_ai_videos')->where('slot', $slot)->first();
        abort_if(! $row, 404);
        $path = $ad ? $row->ad_path : $row->video_path;
        if ($row->status !== 'READY' || ! $path || ($ad && ! $row->ad_body_request_id)
            || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }
        if ($ad && ! DB::table('demo_ai_videos')->where('slot', 'body')->where('request_id', $row->ad_body_request_id)->exists()) {
            abort(404);
        }

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'video/mp4',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function row(string $slot): object
    {
        $this->slot($slot);
        return DB::table('demo_ai_videos')->where('slot', $slot)->first()
            ?? throw new \RuntimeException('No fal request stored for '.$slot.'.');
    }

    private function slot(string $slot): void
    {
        if (! in_array($slot, self::SLOTS, true)) {
            throw ValidationException::withMessages(['slot' => 'Use A, B or body.']);
        }
    }
}
