<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TelemetryUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly array $payload
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('netra.topology'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'TelemetryUpdated';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
