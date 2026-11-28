<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyPollerToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedToken = (string) config('netra.poller_token', '');
        $providedToken = (string) $request->header('X-Netra-Poller-Token', '');

        if ($expectedToken === '' || $providedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
            return response()->json([
                'message' => 'Unauthorized poller request.',
            ], 401);
        }

        return $next($request);
    }
}
