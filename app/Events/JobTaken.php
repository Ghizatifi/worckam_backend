<?php

namespace App\Events;

use App\Models\ServiceRequest;
use App\Support\BroadcastPayload;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class JobTaken implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ServiceRequest $serviceRequest,
    ) {
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("request.{$this->serviceRequest->id}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'job_taken';
    }

    public function broadcastWith(): array
    {
        return [
            'request' => BroadcastPayload::request($this->serviceRequest),
        ];
    }
}
