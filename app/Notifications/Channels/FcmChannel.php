<?php

namespace App\Notifications\Channels;

use App\Models\DeviceToken;
use App\Services\FcmService;
use Illuminate\Support\Facades\Log;

class FcmChannel
{
    public function __construct(
        private readonly FcmService $fcmService,
    ) {
    }

    public function send(object $notifiable, object $notification): void
    {
        if (!method_exists($notification, 'toFcm')) {
            return;
        }

        $tokens = $notifiable->routeNotificationFor('fcm', $notification);
        if (blank($tokens)) {
            return;
        }

        try {
            $payload = $notification->toFcm($notifiable);
            // Aligner avec les canaux créés côté Flutter ([AppNotificationService]) : importance max + son.
            $result = $this->fcmService->sendToTokens(
                (array) $tokens,
                $payload['notification'] ?? [],
                $payload['data'] ?? [],
                $payload['priority'] ?? 'high',
                $payload['android_channel_id'] ?? 'urgent_jobs',
            );

            if (!empty($result['invalid_tokens'])) {
                DeviceToken::query()
                    ->whereIn('token', $result['invalid_tokens'])
                    ->delete();
            }
        } catch (\Throwable $exception) {
            Log::warning('FCM notification failed', [
                'user_id' => $notifiable->id ?? null,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
