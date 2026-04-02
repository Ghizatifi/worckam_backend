<?php

namespace App\Events;

use App\Models\ServiceRequest;
use App\Support\BroadcastPayload;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RequestCanceled implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ServiceRequest $serviceRequest,
        public ?int $actorUserId = null,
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
        return 'request_canceled';
    }

    public function broadcastWith(): array
    {
        return [
            'actor_user_id' => $this->actorUserId,
            'request' => BroadcastPayload::request($this->serviceRequest),
        ];
    }
}
