<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RfidLoginEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public bool $autorizado;
    public string $estacionHash;
    public ?array $data;

    public function __construct(bool $autorizado, string $estacionHash, ?array $data = null)
    {
        $this->autorizado = $autorizado;
        $this->estacionHash = $estacionHash;
        $this->data = $data;
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('rfid-login.' . $this->estacionHash),
        ];
    }

    public function broadcastAs(): string
    {
        return 'rfid.scanned';
    }

    public function broadcastWith(): array
    {
        return [
            'autorizado' => $this->autorizado,
            'estacion_hash' => $this->estacionHash,
            'data' => $this->data,
        ];
    }
}
