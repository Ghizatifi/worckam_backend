<?php

namespace App\Listeners;

use App\Events\RequestCreated;
use App\Jobs\PushAndStoreNotificationJob;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotifyRequestCreated implements ShouldQueue
{
    public bool $afterCommit = true;

    public string $queue = 'default';

    public function handle(RequestCreated $event): void
    {
        $serviceRequest = $event->serviceRequest->loadMissing([
            'user',
            'profession',
            'worker.user',
        ]);

        $payload = [
            'type' => 'new_job',
            'request_id' => $serviceRequest->id,
            'status' => 'sent',
            'deep_link' => "/request/{$serviceRequest->id}",
            'app_type' => 'worker',
        ];
        $title = 'Nouveau job';
        $body = 'Une nouvelle demande est disponible près de vous';

        if ($serviceRequest->worker?->user) {
            PushAndStoreNotificationJob::dispatch(
                userIds: [$serviceRequest->worker->user->id],
                title: $title,
                body: $body,
                payload: $payload,
                appType: 'worker',
                priority: 'high',
                channelId: 'urgent_jobs'
            );

            return;
        }

        $workerIds = User::query()
            ->where('role', 'worker')
            ->whereHas('worker', function ($query) use ($serviceRequest) {
                $query->where('profession_id', $serviceRequest->profession_id)
                    ->where('visible', true)
                    ->where('busy', false);
            })
            ->pluck('id')
            ->all();

        if (!empty($workerIds)) {
            PushAndStoreNotificationJob::dispatch(
                userIds: $workerIds,
                title: $title,
                body: $body,
                payload: $payload,
                appType: 'worker',
                priority: 'high',
                channelId: 'urgent_jobs'
            );
        }
    }
}
