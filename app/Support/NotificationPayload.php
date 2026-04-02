<?php

namespace App\Support;

use App\Enums\ServiceRequestStatus;
use App\Models\Message;
use App\Models\ServiceRequest;

class NotificationPayload
{
    public static function requestCreated(ServiceRequest $serviceRequest): array
    {
        $profession = self::professionName($serviceRequest);
        $customerName = $serviceRequest->user?->name ?? 'Client';

        return self::make(
            type: 'request.created',
            title: 'Nouvelle demande',
            body: $serviceRequest->worker_id
                ? "{$customerName} a créé une demande {$profession}."
                : "Nouvelle demande {$profession} disponible.",
            deepLink: "/request/{$serviceRequest->id}",
            data: self::requestData($serviceRequest),
        );
    }

    public static function requestAccepted(ServiceRequest $serviceRequest): array
    {
        $workerName = $serviceRequest->worker?->user?->name ?? 'Un ouvrier';

        return self::make(
            type: 'request.accepted',
            title: 'Demande acceptée',
            body: "{$workerName} a accepté votre demande.",
            deepLink: "/request/{$serviceRequest->id}",
            data: self::requestData($serviceRequest),
        );
    }

    public static function requestStatusChanged(ServiceRequest $serviceRequest, string $fromStatus, string $toStatus): array
    {
        $body = match ($toStatus) {
            ServiceRequestStatus::EN_ROUTE->value => 'Votre ouvrier est en route.',
            ServiceRequestStatus::ARRIVED->value => 'Votre ouvrier est arrivé.',
            ServiceRequestStatus::IN_PROGRESS->value => 'L’intervention a commencé.',
            ServiceRequestStatus::COMPLETED->value => 'L’intervention est terminée.',
            default => "Le statut de la demande est maintenant {$toStatus}.",
        };

        return self::make(
            type: 'request.status_changed',
            title: 'Mise à jour de demande',
            body: $body,
            deepLink: "/request/{$serviceRequest->id}",
            data: array_merge(self::requestData($serviceRequest), [
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
            ]),
        );
    }

    public static function requestCanceled(ServiceRequest $serviceRequest): array
    {
        return self::make(
            type: 'request.canceled',
            title: 'Demande annulée',
            body: 'Cette demande a été annulée par le client.',
            deepLink: "/request/{$serviceRequest->id}",
            data: self::requestData($serviceRequest),
        );
    }

    public static function requestRejectedFinal(ServiceRequest $serviceRequest): array
    {
        return self::make(
            type: 'request.rejected_final',
            title: 'Demande rejetée',
            body: 'Votre demande a été rejetée.',
            deepLink: "/request/{$serviceRequest->id}",
            data: self::requestData($serviceRequest),
        );
    }

    public static function chatMessageCreated(Message $message): array
    {
        $senderName = $message->sender?->name ?? 'Nouveau message';
        $preview = match ($message->type) {
            'image' => 'Vous avez recu une image.',
            'audio' => 'Vous avez recu un message vocal.',
            'location' => 'Vous avez recu une localisation.',
            default => $message->text ?: 'Vous avez recu un nouveau message.',
        };

        return self::make(
            type: 'chat.message_created',
            title: $senderName,
            body: $preview,
            deepLink: "/chat/{$message->conversation_id}",
            data: [
                'conversation_id' => $message->conversation_id,
                'message_id' => $message->id,
                'request_id' => $message->conversation?->request_id,
                'sender_id' => $message->sender_id,
                'message_type' => $message->type,
            ],
        );
    }

    private static function requestData(ServiceRequest $serviceRequest): array
    {
        return [
            'request_id' => $serviceRequest->id,
            'status' => $serviceRequest->status,
            'customer_id' => $serviceRequest->user_id,
            'worker_id' => $serviceRequest->worker_id,
            'profession_id' => $serviceRequest->profession_id,
        ];
    }

    private static function professionName(ServiceRequest $serviceRequest): string
    {
        return $serviceRequest->profession?->name_fr
            ?? $serviceRequest->profession?->name_en
            ?? $serviceRequest->profession?->name_ar
            ?? 'service';
    }

    private static function make(string $type, string $title, string $body, string $deepLink, array $data): array
    {
        return [
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'deep_link' => $deepLink,
            'data' => $data,
        ];
    }
}
