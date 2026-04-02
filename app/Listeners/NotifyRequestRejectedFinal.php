<?php

namespace App\Listeners;

use App\Events\RequestRejectedFinal;
use App\Notifications\AppNotification;
use App\Support\NotificationPayload;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotifyRequestRejectedFinal implements ShouldQueue
{
    public bool $afterCommit = true;

    public string $queue = 'high';

    public function handle(RequestRejectedFinal $event): void
    {
        $serviceRequest = $event->serviceRequest->loadMissing('user');

        if (!$serviceRequest->user) {
            return;
        }

        $serviceRequest->user->notify(
            new AppNotification(NotificationPayload::requestRejectedFinal($serviceRequest), 'customer')
        );
    }
}
