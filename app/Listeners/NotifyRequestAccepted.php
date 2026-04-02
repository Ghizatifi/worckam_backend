<?php

namespace App\Listeners;

use App\Events\RequestAccepted;
use App\Notifications\AppNotification;
use App\Support\NotificationPayload;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotifyRequestAccepted implements ShouldQueue
{
    public bool $afterCommit = true;

    public string $queue = 'high';

    public function handle(RequestAccepted $event): void
    {
        $serviceRequest = $event->serviceRequest->loadMissing([
            'user',
            'worker.user',
        ]);

        if (!$serviceRequest->user) {
            return;
        }

        $serviceRequest->user->notify(
            new AppNotification(NotificationPayload::requestAccepted($serviceRequest), 'customer')
        );
    }
}
