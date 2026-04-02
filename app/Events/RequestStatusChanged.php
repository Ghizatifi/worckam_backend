<?php

namespace App\Events;

use App\Models\ServiceRequest;
use App\Support\BroadcastPayload;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RequestStatusChanged implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ServiceRequest $serviceRequest,
        public string $fromStatus,
        public string $toStatus,
    ) {
    }

    public function broadcastOn(): array
    {
        $serviceRequest = $this->serviceRequest->loadMissing('worker.user');

        $channels = [
            new PrivateChannel("user.{$serviceRequest->user_id}"),
            new PrivateChannel("request.{$serviceRequest->id}"),
        ];

        if ($serviceRequest->worker?->user_id) {
            $channels[] = new PrivateChannel("user.{$serviceRequest->worker->user_id}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'request_status_changed';
    }

    public function broadcastWith(): array
    {
        return [
            'from_status' => $this->fromStatus,
            'to_status' => $this->toStatus,
            'request' => BroadcastPayload::request($this->serviceRequest),
        ];
    }
}
