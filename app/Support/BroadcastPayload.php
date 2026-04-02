<?php

namespace App\Support;

use App\Models\Message;
use App\Models\ServiceRequest;

class BroadcastPayload
{
    public static function request(ServiceRequest $serviceRequest): array
    {
        $serviceRequest->loadMissing([
            'user',
            'worker.user',
            'profession',
            'conversation',
        ]);

        return [
            'id' => $serviceRequest->id,
            'status' => $serviceRequest->status,
            'customer_id' => $serviceRequest->user_id,
            'worker_id' => $serviceRequest->worker_id,
            'profession_id' => $serviceRequest->profession_id,
            'conversation_id' => $serviceRequest->conversation?->id,
            'deep_link' => "/request/{$serviceRequest->id}",
            'customer' => $serviceRequest->user ? [
                'id' => $serviceRequest->user->id,
                'name' => $serviceRequest->user->name,
                'phone' => $serviceRequest->user->phone,
            ] : null,
            'worker' => $serviceRequest->worker?->user ? [
                'id' => $serviceRequest->worker->id,
                'user_id' => $serviceRequest->worker->user->id,
                'name' => $serviceRequest->worker->user->name,
                'phone' => $serviceRequest->worker->user->phone,
                'image' => $serviceRequest->worker->image,
            ] : null,
            'profession' => $serviceRequest->profession ? [
                'id' => $serviceRequest->profession->id,
                'name' => $serviceRequest->profession->name_fr
                    ?? $serviceRequest->profession->name_en
                    ?? $serviceRequest->profession->name_ar
                    ?? '',
            ] : null,
        ];
    }

    public static function message(Message $message): array
    {
        $message->loadMissing([
            'sender',
            'conversation.request',
        ]);

        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'request_id' => $message->conversation?->request_id,
            'sender_id' => $message->sender_id,
            'type' => $message->type,
            'text' => $message->text,
            'media_url' => $message->media_url,
            'audio_duration_ms' => $message->audio_duration_ms,
            'lat' => $message->lat,
            'lng' => $message->lng,
            'label' => $message->label,
            'read_at' => optional($message->read_at)?->toISOString(),
            'created_at' => optional($message->created_at)?->toISOString(),
            'deep_link' => "/chat/{$message->conversation_id}",
            'sender' => $message->sender ? [
                'id' => $message->sender->id,
                'name' => $message->sender->name,
                'phone' => $message->sender->phone,
            ] : null,
        ];
    }
}
