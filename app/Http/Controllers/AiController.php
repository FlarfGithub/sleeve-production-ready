<?php

namespace App\Http\Controllers;

use App\Services\Ai\FalGateway;
use Illuminate\Http\Request;

final class AiController extends Controller
{
    private function authorizeLocal(Request $request): void
    {
        // The scaffold has no tenant authentication. Require a separate operator
        // token, and disable these routes outside local/testing environments.
        $expected = config('sleeve-ai.access_token');
        $provided = $request->bearerToken();
        abort_unless(app()->environment(['local', 'testing']) && is_string($expected)
            && strlen($expected) >= 32 && is_string($provided) && hash_equals($expected, $provided), 403);
    }

    public function submit(Request $request, FalGateway $gateway, string $operation)
    {
        $this->authorizeLocal($request);
        if (config('sleeve-ai.mode') === 'fal') {
            $request->validate(['consent' => 'accepted']);
        }

        return response()->json($gateway->submit($operation, $request->all()), 202);
    }

    public function status(Request $request, FalGateway $gateway, string $operation, string $requestId): array
    {
        $this->authorizeLocal($request);

        return $gateway->status($operation, $requestId);
    }

    public function result(Request $request, FalGateway $gateway, string $operation, string $requestId): array
    {
        $this->authorizeLocal($request);

        return $gateway->result($operation, $requestId);
    }
}
