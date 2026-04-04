<?php

namespace App\Listeners;

use App\Events\ChatMessageCreated;

/**
 * Le push FCM + enregistrement BDD pour les messages chat est géré par
 * [ConversationController::storeMessage] via [PushAndStoreNotificationJob]
 * (canal chat_messages_v2, après commit). Ce listener reste enregistré pour
 * ne pas casser [EventServiceProvider] ; un second dispatch ici dupliquait
 * notifications BDD et FCM.
 */
class NotifyChatMessageCreated
{
    public function handle(ChatMessageCreated $event): void
    {
        // Intentionnellement vide : voir ConversationController::storeMessage.
    }
}
