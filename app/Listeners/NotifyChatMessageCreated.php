<?php

namespace App\Listeners;

use App\Events\ChatMessageCreated;
use App\Jobs\PushAndStoreNotificationJob;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Str;

class NotifyChatMessageCreated implements ShouldQueue
{
    public bool $afterCommit = true;

    public string $queue = 'high';

    public function handle(ChatMessageCreated $event): void
    {
        $message = $event->message->loadMissing([
            'sender',
            'conversation.customer',
            'conversation.request.worker.user',
        ]);

        $conversation = $message->conversation;
        if (!$conversation) {
            return;
        }

        $recipient = $message->sender_id === $conversation->customer_id
            ? $conversation->request?->worker?->user
            : $conversation->customer;

        if (!$recipient instanceof User || $recipient->id === $message->sender_id) {
            return;
        }

        $messageText = trim((string) ($message->text ?? ''));
        $body = $messageText !== ''
            ? Str::limit($messageText, 120)
            : 'Vous avez recu un nouveau message.';

        $payload = [
            'type' => 'chat_message',
            'conversation_id' => $conversation->id,
            'deep_link' => "/chat/{$conversation->id}",
        ];

        if (!blank($conversation->request_id)) {
            $payload['request_id'] = $conversation->request_id;
        }

        PushAndStoreNotificationJob::dispatch(
            userIds: [$recipient->id],
            title: 'Nouveau message',
            body: $body,
            payload: $payload,
            appType: $recipient->isWorker() ? 'worker' : 'customer',
            priority: 'high',
            channelId: 'default'
        );
    }
}
