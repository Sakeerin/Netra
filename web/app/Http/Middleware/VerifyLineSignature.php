<?php

namespace App\Http\Middleware;

use App\Models\NotificationChannel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyLineSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $signature = (string) $request->header('X-Line-Signature', '');
        if ($signature === '') {
            return response()->json(['message' => 'Missing X-Line-Signature header.'], 401);
        }

        $rawBody = $request->getContent();

        // Gather candidate secrets from active LINE channels + fallback .env
        $candidates = [];
        $channels = NotificationChannel::query()
            ->where('driver', 'line_messaging')
            ->get();

        foreach ($channels as $ch) {
            $cfg = $ch->getDecryptedConfig();
            if (! empty($cfg['channel_secret'])) {
                $candidates[] = [
                    'secret' => (string) $cfg['channel_secret'],
                    'access_token' => (string) ($cfg['channel_access_token'] ?? ''),
                ];
            }
        }

        $envSecret = (string) config('netra.line.channel_secret', '');
        if ($envSecret !== '') {
            $candidates[] = [
                'secret' => $envSecret,
                'access_token' => (string) config('netra.line.channel_access_token', ''),
            ];
        }

        foreach ($candidates as $candidate) {
            $expected = base64_encode(hash_hmac('sha256', $rawBody, $candidate['secret'], true));
            if (hash_equals($expected, $signature)) {
                $request->attributes->set('line_access_token', $candidate['access_token']);
                return $next($request);
            }
        }

        return response()->json(['message' => 'Invalid X-Line-Signature.'], 401);
    }
}
