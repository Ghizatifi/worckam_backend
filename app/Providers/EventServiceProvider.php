<?php

namespace App\Providers;

use App\Events\ChatMessageCreated;
use App\Events\RequestAccepted;
use App\Events\RequestCanceled;
use App\Events\RequestCreated;
use App\Events\RequestRejectedFinal;
use App\Events\RequestStatusChanged;
use App\Listeners\NotifyChatMessageCreated;
use App\Listeners\NotifyRequestAccepted;
use App\Listeners\NotifyRequestCanceled;
use App\Listeners\NotifyRequestCreated;
use App\Listeners\NotifyRequestRejectedFinal;
use App\Listeners\NotifyRequestStatusChanged;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        RequestCreated::class => [
            NotifyRequestCreated::class,
        ],
        RequestAccepted::class => [
            NotifyRequestAccepted::class,
        ],
        RequestStatusChanged::class => [
            NotifyRequestStatusChanged::class,
        ],
        RequestCanceled::class => [
            NotifyRequestCanceled::class,
        ],
        RequestRejectedFinal::class => [
            NotifyRequestRejectedFinal::class,
        ],
        ChatMessageCreated::class => [
            NotifyChatMessageCreated::class,
        ],
    ];
}
