<?php

namespace App\Listeners;

use App\Events\RequestRejectedFinal;

/**
 * Push rejet : [RequestController::updateStatus] quand status = rejected
 * ([PushAndStoreNotificationJob]). Évite le doublon avec [AppNotification].
 */
class NotifyRequestRejectedFinal
{
    public function handle(RequestRejectedFinal $event): void
    {
        // Intentionnellement vide : voir RequestController::dispatchRequestStatusChangePush.
    }
}
