<?php

namespace App\Http\Middleware;

use App\Services\Media\AlbumMedia;
use Closure;
use Illuminate\Http\Middleware\ValidatePostSize;

final class ValidateUploadSize extends ValidatePostSize
{
    public function handle($request, Closure $next)
    {
        // Laravel checks post_max_size even for raw PUT bodies, which PHP does not parse as forms.
        if ($request->getRealMethod() === 'PUT'
            && $request->header('Content-Type') === 'application/octet-stream'
            && preg_match('~^api/(?:workspace|v1)/albums/[0-9]{1,18}/tracks$~D', $request->path())) {
            abort_if($request->server('CONTENT_LENGTH') > AlbumMedia::MAX_AUDIO_BYTES, 413, 'Maximum track size is 200 MiB.');

            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
