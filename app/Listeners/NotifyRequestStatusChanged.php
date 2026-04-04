<?php

namespace App\Listeners;

use App\Events\RequestStatusChanged;

/**
 * Push + BDD pour les changements de statut : [RequestController::updateStatus] via
 * [PushAndStoreNotificationJob] (request_updates_v2). Ce listener évitait les doublons
 * [AppNotification] + ciblait uniquement le client ; désactivé pour une seule source de vérité.
 */
class NotifyRequestStatusChanged
{
    public function handle(RequestStatusChanged $event): void
    {
        // Intentionnellement vide : voir RequestController::dispatchRequestStatusChangePush.
    }
}
