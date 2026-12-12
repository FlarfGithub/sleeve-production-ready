<?php

namespace App\Http\Controllers;

use App\Services\Ai\MediaDuration;
use App\Services\Ai\WorkspaceAi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

final class WorkspaceAiController extends Controller
{
    public function __construct(private WorkspaceAi $ai) {}

    private function ensureScope(Request $request, string $id): void
    {
        if ($request->routeIs('workspace.album-ai.*')) {
            abort_unless(\App\Models\Album::where('user_id', $request->user()->id)->whereKey($id)->exists(), 404);
        }
    }

    private function coverKey(Request $request, string $releaseId): string
    {
        return 'workspace-ai:cover:'.$request->user()->id.':'.($request->routeIs('workspace.album-ai.*') ? 'album:' : '').$releaseId;
    }

    public function options(Request $request, string $releaseId): JsonResponse
    {
        $this->ensureScope($request, $releaseId);
        $options = $this->ai->options();
        if ($options['mode'] === 'live' && $options['actions']['cover-draft']) {
            if ($id = Cache::get($this->coverKey($request, $releaseId))) {
                $options['coverId'] = $id;
            }
        }

        return response()->json($options)->header('Cache-Control', 'no-store');
    }

    public function submit(Request $request, string $releaseId, string $action): array|JsonResponse
    {
        $this->ensureScope($request, $releaseId);
        $options = $this->ai->options();
        abort_unless($options['actions'][$action], 503);
        $live = $options['mode'] === 'live';
        $rules = $action === 'transcribe'
            ? ['audio' => 'required|file|max:2929|mimetypes:audio/mpeg,audio/wav,audio/x-wav']
            : ['prompt' => 'required|string|max:2000'];
        if ($live) {
            $rules['consent'] = 'accepted';
        }
        $data = Validator::make($request->post() + $request->allFiles(), $rules)->validate();
        $durationMs = $action === 'transcribe' ? MediaDuration::check('audio', $data['audio']->getPathname(), 60) : null;
        if (! $live) {
            return ['provider' => 'mock', 'status' => 'COMPLETED'];
        }

        return $this->providerResponse(fn () => match ($action) {
            'cover-draft' => $this->queueCover($this->coverKey($request, $releaseId), $data['prompt']),
            'brief' => $this->ai->brief($data['prompt']),
            'transcribe' => $this->ai->transcribe($data['audio']->getPathname(), $durationMs),
        });
    }

    private function queueCover(string $key, string $prompt): array
    {
        $job = $this->ai->cover($prompt);
        Cache::put($key, $job['requestId'], now()->addHour());

        return $job;
    }

    public function coverResult(Request $request, string $releaseId, string $requestId): JsonResponse
    {
        $this->ensureScope($request, $releaseId);
        $options = $this->ai->options();
        abort_unless($options['mode'] === 'live' && $options['actions']['cover-draft'], 503);
        Validator::make($request->post(), ['consent' => 'accepted'])->validate();
        abort_unless(Cache::get($this->coverKey($request, $releaseId)) === $requestId, 404);

        return $this->providerResponse(function () use ($request, $releaseId, $requestId) {
            $result = $this->ai->coverResult($requestId);
            if (isset($result['url'])) {
                Cache::put($this->coverKey($request, $releaseId).':url', $result['url'], now()->addHour());
            }

            return $result;
        });
    }

    public function albumCoverImage(Request $request, string $releaseId, string $requestId): Response
    {
        $this->ensureScope($request, $releaseId);
        $key = $this->coverKey($request, $releaseId);
        abort_unless(Cache::get($key) === $requestId, 404);
        $url = Cache::get($key.':url');
        abort_unless(is_string($url) && preg_match('~^https://(?:[a-z0-9-]+\.)*fal\.media/~i', $url), 404);

        try {
            // Stream the completed fal image with a hard byte limit; never follow redirects.
            $remote = Http::accept('image/png, image/jpeg, image/webp')->withOptions(['stream' => true])
                ->connectTimeout(5)->timeout(20)->withoutRedirecting()->get($url);
            if (! $remote->successful() || (int) $remote->header('Content-Length') > 10 * 1024 * 1024) {
                abort(502);
            }
            $body = $remote->toPsrResponse()->getBody();
            $bytes = '';
            while (! $body->eof()) {
                $bytes .= $body->read(65536);
                if (strlen($bytes) > 10 * 1024 * 1024) {
                    abort(502);
                }
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            $dimensions = @getimagesizefromstring($bytes);
            if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true) || ! $dimensions
                || max($dimensions[0], $dimensions[1]) > 6000) {
                abort(502);
            }

            return response($bytes, 200, [
                'Content-Type' => $mime, 'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (\Throwable) {
            abort(502, 'Cover image unavailable.');
        }
    }

    private function providerResponse(callable $call): JsonResponse
    {
        try {
            return response()->json($call())->header('Cache-Control', 'no-store');
        } catch (\Throwable) {
            return response()->json(['message' => 'AI request failed.'], 502);
        }
    }
}
