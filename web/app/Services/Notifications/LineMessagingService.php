<?php

namespace App\Services\Notifications;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class LineMessagingService
{
    public const PUSH_ENDPOINT = 'https://api.line.me/v2/bot/message/push';
    public const REPLY_ENDPOINT = 'https://api.line.me/v2/bot/message/reply';

    /**
     * Send a single Push Message (supports groupId, roomId, or userId) with X-Line-Retry-Key idempotency.
     *
     * @return array{ok: bool, http_status: ?int, request_id: ?string, retryable: bool, error: ?string}
     */
    public function pushFlexMessage(
        string $channelAccessToken,
        string $targetId,
        array $flexMessage,
        string $retryKey
    ): array {
        if ($channelAccessToken === '' || $targetId === '') {
            return [
                'ok' => false,
                'http_status' => 400,
                'request_id' => null,
                'retryable' => false,
                'error' => 'Missing LINE channel_access_token or target_id.',
            ];
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => 'Bearer '.$channelAccessToken,
                    'Content-Type' => 'application/json',
                    'X-Line-Retry-Key' => $retryKey,
                ])
                ->post(self::PUSH_ENDPOINT, [
                    'to' => $targetId,
                    'messages' => [$flexMessage],
                ]);

            $status = $response->status();
            $requestId = $response->header('X-Line-Request-Id') ?: null;

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'http_status' => $status,
                    'request_id' => $requestId,
                    'retryable' => false,
                    'error' => null,
                ];
            }

            // Spec Section 9.2.1: Retry ONLY on 429 or 5xx; never retry on 400/401/403
            $retryable = $status === 429 || $status >= 500;
            $errorBody = $response->json('message') ?? substr($response->body(), 0, 500);

            return [
                'ok' => false,
                'http_status' => $status,
                'request_id' => $requestId,
                'retryable' => $retryable,
                'error' => "LINE HTTP {$status}: {$errorBody}",
            ];
        } catch (ConnectionException $e) {
            return [
                'ok' => false,
                'http_status' => null,
                'request_id' => null,
                'retryable' => true,
                'error' => 'Connection timeout: '.$e->getMessage(),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'http_status' => null,
                'request_id' => null,
                'retryable' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Reply to a LINE Webhook event using replyToken (consumes 0 Push message quota).
     */
    public function replyTextMessage(string $channelAccessToken, string $replyToken, string $text): bool
    {
        if ($channelAccessToken === '' || $replyToken === '') {
            return false;
        }

        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'Authorization' => 'Bearer '.$channelAccessToken,
                    'Content-Type' => 'application/json',
                ])
                ->post(self::REPLY_ENDPOINT, [
                    'replyToken' => $replyToken,
                    'messages' => [
                        [
                            'type' => 'text',
                            'text' => $text,
                        ],
                    ],
                ]);

            return $response->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
