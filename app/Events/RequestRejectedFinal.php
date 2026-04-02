<?php

namespace App\Events;

use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RequestRejectedFinal
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ServiceRequest $serviceRequest,
        public ?int $actorUserId = null,
    ) {
    }
}
