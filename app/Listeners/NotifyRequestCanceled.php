<?php

namespace App\Listeners;

use App\Events\RequestCanceled;

/**
 * Push annulation : [RequestController::updateStatus] quand status = canceled
 * ([PushAndStoreNotificationJob]). Évite le doublon avec [AppNotification].
 */
class NotifyRequestCanceled
{
    public function handle(RequestCanceled $event): void
    {
        // Intentionnellement vide : voir RequestController::dispatchRequestStatusChangePush.
    }
}
