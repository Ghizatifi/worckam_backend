<?php

namespace App\Events;

use App\Models\Message;
use App\Models\User;
use App\Support\BroadcastPayload;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChatMessageCreated implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Message $message,
    ) {
    }

    public function broadcastOn(): array
    {
        $message = $this->message->loadMissing([
            'conversation.customer',
            'conversation.request.worker.user',
            'sender',
        ]);

        $channels = [
            new PrivateChannel("conversation.{$message->conversation_id}"),
        ];

        $recipient = $message->sender_id === $message->conversation?->customer_id
            ? $message->conversation?->request?->worker?->user
            : $message->conversation?->customer;

        if ($recipient instanceof User) {
            $channels[] = new PrivateChannel("user.{$recipient->id}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'chat_message';
    }

    public function broadcastWith(): array
    {
        return [
            'message' => BroadcastPayload::message($this->message),
        ];
    }
}
