<?php

namespace App\Events\Scoring;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DerbyScoringUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public int $derbyId,
        public string $action = 'UPDATED',
        public ?int $resultId = null,
    ) {
    }

    /**
     * Broadcast over a public channel for arena screens and public viewers.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('derby.' . $this->derbyId),
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'DerbyScoringUpdated';
    }

    /**
     * Data payload sent through Reverb WebSockets.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'derbyId' => $this->derbyId,
            'action' => $this->action,
            'resultId' => $this->resultId,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
