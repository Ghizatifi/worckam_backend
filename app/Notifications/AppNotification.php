<?php

namespace App\Notifications;

use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AppNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly array $payload,
        private readonly ?string $appType = null,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        return $this->databasePayload();
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->databasePayload();
    }

    public function toFcm(object $notifiable): array
    {
        return [
            'notification' => [
                'title' => $this->payload['title'],
                'body' => $this->payload['body'],
            ],
            'data' => [
                'type' => $this->payload['type'],
                'deep_link' => $this->payload['deep_link'],
                ...($this->payload['data'] ?? []),
            ],
        ];
    }

    public function targetAppType(): ?string
    {
        return $this->appType;
    }

    private function databasePayload(): array
    {
        return [
            'type' => $this->payload['type'],
            'title' => $this->payload['title'],
            'body' => $this->payload['body'],
            'deep_link' => $this->payload['deep_link'],
            'data' => $this->payload['data'] ?? [],
        ];
    }
}
