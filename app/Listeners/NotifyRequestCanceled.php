<?php

namespace App\Listeners;

use App\Events\RequestCanceled;
use App\Notifications\AppNotification;
use App\Support\NotificationPayload;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotifyRequestCanceled implements ShouldQueue
{
    public bool $afterCommit = true;

    public string $queue = 'high';

    public function handle(RequestCanceled $event): void
    {
        $serviceRequest = $event->serviceRequest->loadMissing('worker.user');
        $recipient = $serviceRequest->worker?->user;

        if (!$recipient || $recipient->id === $event->actorUserId) {
            return;
        }

        $recipient->notify(
            new AppNotification(NotificationPayload::requestCanceled($serviceRequest), 'worker')
        );
    }
}
