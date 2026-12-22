<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LocationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $userId,
        public float $latitude,
        public float $longitude,
        public ?string $updatedAt = null,
        public ?int $bookingId = null,
    ) {}

    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel("providers.{$this->userId}")];

        if ($this->bookingId) {
            $channels[] = new PrivateChannel("bookings.{$this->bookingId}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'LocationUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'user_id' => $this->userId,
            'booking_id' => $this->bookingId,
            'lat' => $this->latitude,
            'lng' => $this->longitude,
            'updated_at' => $this->updatedAt,
        ];
    }
}