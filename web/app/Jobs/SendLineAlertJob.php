<?php

namespace App\Jobs;

use App\Models\AlertDeliveryLog;
use App\Models\NotificationChannel;
use App\Services\Notifications\LineMessagingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use RuntimeException;

class SendLineAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public string $retryKey;

    public function __construct(
        public readonly int $channelId,
        public readonly string $targetId,
        public readonly array $flexMessage,
        public readonly string $eventType = 'triggered',
        public readonly ?int $alertId = null,
        ?string $retryKey = null
    ) {
        // Persist a fixed UUIDv4 retry key across queue retries so LINE deduplicates retries
        $this->retryKey = $retryKey ?: (string) Str::uuid();
    }

    /**
     * Spec Section 9.2.1: Exponential Backoff (10s, 30s, 60s).
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(LineMessagingService $lineService): void
    {
        $channel = NotificationChannel::find($this->channelId);
        if (! $channel) {
            return;
        }

        $config = $channel->getDecryptedConfig();
        $accessToken = (string) ($config['channel_access_token'] ?? config('netra.line.channel_access_token', ''));

        $result = $lineService->pushFlexMessage(
            $accessToken,
            $this->targetId,
            $this->flexMessage,
            $this->retryKey
        );

        // Update existing log row for this retryKey if retrying, otherwise create
        $existingLog = AlertDeliveryLog::query()
            ->where('channel_id', $this->channelId)
            ->where('retry_key', $this->retryKey)
            ->first();

        $payload = [
            'alert_id' => $this->alertId,
            'channel_id' => $this->channelId,
            'event_type' => $this->eventType,
            'target_id' => $this->targetId,
            'retry_key' => $this->retryKey,
            'status' => $result['ok'] ? 'sent' : 'failed',
            'http_status' => $result['http_status'],
            'provider_request_id' => $result['request_id'],
            'error_message' => $result['error'],
            'sent_at' => now(),
        ];

        if ($existingLog) {
            $existingLog->update($payload);
        } else {
            AlertDeliveryLog::create($payload);
        }

        if (! $result['ok'] && $result['retryable']) {
            throw new RuntimeException($result['error'] ?? 'Retryable LINE API error');
        }
    }
}
