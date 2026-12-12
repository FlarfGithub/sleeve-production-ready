<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;

class CloudHealthTrustHosts extends TrustHosts
{
    public function handle(Request $request, $next)
    {
        if ($request->is('up') && $this->shouldSpecifyTrustedHosts()) {
            Request::setTrustedHosts([
                ...$this->hosts(),
                '^\[[a-fA-F0-9:]+\]$',
            ]);

            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
