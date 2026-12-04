<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SensorPresenciaEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public bool $presencia;
    public string $estacionHash;

    public function __construct(bool $presencia, string $estacionHash)
    {
        $this->presencia = $presencia;
        $this->estacionHash = $estacionHash;
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('sensor-presencia.' . $this->estacionHash),
        ];
    }

    public function broadcastAs(): string
    {
        return 'sensor.presencia';
    }

    public function broadcastWith(): array
    {
        return [
            'presencia' => $this->presencia,
            'estacion_hash' => $this->estacionHash,
        ];
    }
}
