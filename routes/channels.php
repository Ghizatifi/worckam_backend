<?php

/**
 * Autorisation des canaux privés Reverb / Echo.
 *
 * Côté client (Echo, Laravel Echo, etc.), les abonnements utilisent le préfixe "private-".
 * Exemples :
 *   private-user.{userId}        → route Laravel : user.{userId}
 *   private-request.{requestId} → route Laravel : request.{requestId}
 *   private-conversation.{id}    → route Laravel : conversation.{conversationId}
 *
 * L’endpoint d’auth HTTP : POST /broadcasting/auth (Bearer token), middleware auth:sanctum.
 */

use App\Enums\ServiceRequestStatus;
use App\Models\Conversation;
use App\Models\ServiceRequest;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('user.{userId}', function ($user, int $userId) {
    return $user->id === $userId;
});

Broadcast::channel('request.{requestId}', function ($user, int $requestId) {
    $serviceRequest = ServiceRequest::with('worker')->find($requestId);

    if (!$serviceRequest) {
        return false;
    }

    if ($serviceRequest->user_id === $user->id) {
        return true;
    }

    $worker = $user->worker;

    if (!$worker) {
        return false;
    }

    if ($serviceRequest->worker_id === $worker->id) {
        return true;
    }

    return $serviceRequest->worker_id === null
        && $serviceRequest->profession_id === $worker->profession_id
        && $serviceRequest->status === ServiceRequestStatus::SENT->value;
});

Broadcast::channel('conversation.{conversationId}', function ($user, int $conversationId) {
    $conversation = Conversation::find($conversationId);

    if (!$conversation) {
        return false;
    }

    if ($conversation->customer_id === $user->id) {
        return true;
    }

    return $user->worker?->id === $conversation->worker_id;
});
