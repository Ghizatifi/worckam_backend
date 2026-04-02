<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\AppDatabaseNotification;
use App\Services\FcmService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PushAndStoreNotificationJob implements ShouldQueue
{
    use Queueable;

    public bool $afterCommit = true;

    public string $queue = 'notifications_high';

    /**
     * @param  array<int, int|string>  $userIds
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private readonly array $userIds,
        private readonly string $title,
        private readonly string $body,
        private readonly array $payload = [],
        private readonly ?string $appType = null,
        private readonly string $priority = 'high',
        private readonly string $channelId = 'default'
    ) {
        $this->onQueue('notifications_high');
    }

    public function handle(FcmService $fcmService): void
    {
        $ids = collect($this->userIds)
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return;
        }

        $databasePayload = array_merge($this->payload, [
            'title' => $this->title,
            'body' => $this->body,
        ]);

        User::query()
            ->whereIn('id', $ids)
            ->get()
            ->each(function (User $user) use ($fcmService, $databasePayload): void {
                $user->notify(new AppDatabaseNotification($databasePayload));

                $fcmService->sendToUser(
                    $user,
                    $this->title,
                    $this->body,
                    $this->payload,
                    $this->appType,
                    $this->priority,
                    $this->channelId
                );
            });
    }
}
