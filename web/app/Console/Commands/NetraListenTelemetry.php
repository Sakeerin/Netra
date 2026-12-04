<?php

namespace App\Console\Commands;

use App\Events\TelemetryUpdated;
use App\Events\TopologyChanged;
use App\Services\AlertEvaluator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

class NetraListenTelemetry extends Command
{
    protected $signature = 'netra:listen-telemetry {--once : Process a single payload for testing}';

    protected $description = 'Subscribe to Redis netra:telemetry & netra:topology channels, broadcast to Reverb, and evaluate NOC alerts';

    public function handle(AlertEvaluator $alertEvaluator): int
    {
        $telemetryChannel = (string) config('netra.redis_channels.telemetry', 'netra:telemetry');
        $topologyChannel = (string) config('netra.redis_channels.topology', 'netra:topology');

        $this->info("Listening on Redis Pub/Sub channels: [{$telemetryChannel}, {$topologyChannel}]...");

        while (true) {
            try {
                // Create a dedicated unprefixed Redis connection for raw Go Poller Pub/Sub channel names
                $connection = Redis::connection('default');

                $connection->psubscribe(['*netra:telemetry', '*netra:topology'], function (string $message, string $channel) use ($alertEvaluator) {
                    $this->processIncomingMessage($channel, $message, $alertEvaluator);
                });
            } catch (Throwable $e) {
                Log::warning('NetraListenTelemetry Redis subscriber disconnected, retrying in 3s', [
                    'error' => $e->getMessage(),
                ]);
                if ($this->option('once')) {
                    return self::FAILURE;
                }
                sleep(3);
            }
        }
    }

    public function processIncomingMessage(string $channel, string $rawJson, AlertEvaluator $alertEvaluator): void
    {
        $decoded = json_decode($rawJson, true);
        if (! is_array($decoded)) {
            return;
        }

        if (str_ends_with($channel, 'netra:telemetry')) {
            try {
                broadcast(new TelemetryUpdated($decoded));
            } catch (Throwable $e) {
                Log::debug('Reverb broadcast skipped/failed for TelemetryUpdated', ['error' => $e->getMessage()]);
            }

            try {
                $alertEvaluator->evaluateTelemetry($decoded);
            } catch (Throwable $e) {
                Log::error('AlertEvaluator error during telemetry evaluation', ['error' => $e->getMessage()]);
            }

            return;
        }

        if (str_ends_with($channel, 'netra:topology')) {
            try {
                broadcast(new TopologyChanged($decoded));
            } catch (Throwable $e) {
                Log::debug('Reverb broadcast skipped/failed for TopologyChanged', ['error' => $e->getMessage()]);
            }
        }
    }
}
