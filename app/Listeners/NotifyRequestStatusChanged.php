<?php

namespace App\Listeners;

use App\Enums\ServiceRequestStatus;
use App\Events\RequestStatusChanged;
use App\Notifications\AppNotification;
use App\Support\NotificationPayload;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotifyRequestStatusChanged implements ShouldQueue
{
    public bool $afterCommit = true;

    public string $queue = 'high';

    public function handle(RequestStatusChanged $event): void
    {
        if (!in_array($event->toStatus, [
            ServiceRequestStatus::EN_ROUTE->value,
            ServiceRequestStatus::ARRIVED->value,
            ServiceRequestStatus::IN_PROGRESS->value,
            ServiceRequestStatus::COMPLETED->value,
        ], true)) {
            return;
        }

        $serviceRequest = $event->serviceRequest->loadMissing('user');

        if (!$serviceRequest->user) {
            return;
        }

        $serviceRequest->user->notify(
            new AppNotification(
                NotificationPayload::requestStatusChanged(
                    $serviceRequest,
                    $event->fromStatus,
                    $event->toStatus,
                ),
                'customer',
            )
        );
    }
}
