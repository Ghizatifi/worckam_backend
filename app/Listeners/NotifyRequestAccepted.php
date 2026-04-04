<?php

namespace App\Listeners;

use App\Events\RequestAccepted;
use App\Notifications\AppNotification;
use App\Support\NotificationPayload;

/**
 * Synchrone (pas ShouldQueue) : le broadcast [RequestAccepted] est déjà immédiat (ShouldBroadcastNow),
 * alors que les listeners en file n’étaient jamais exécutés sans queue worker → aucun FCM / BDD.
 * L’événement utilise ShouldDispatchAfterCommit : ce listener s’exécute après le commit, dans la même requête HTTP.
 */
class NotifyRequestAccepted
{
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
