<?php

namespace App\Http\Controllers\Api;

use App\Events\RequestAccepted;
use App\Events\RequestCanceled;
use App\Events\RequestCreated;
use App\Events\JobTaken;
use App\Events\RequestRejectedFinal;
use App\Events\RequestStatusChanged;
use App\Http\Controllers\Controller;
use App\Enums\ServiceRequestStatus;
use App\Jobs\PushAndStoreNotificationJob;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RequestController extends Controller
{
    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'profession_id' => 'required|exists:professions,id',
            'worker_id' => 'nullable|exists:workers,id',
            'description' => 'nullable|string',
            'images' => 'nullable|array',
            'images.*' => 'string|url',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'scheduled_at' => 'nullable|date',
            'urgent' => 'nullable|boolean',
        ]);

        $sr = DB::transaction(function () use ($request) {
            $serviceRequest = ServiceRequest::create([
                'user_id' => $request->user()->id,
                'worker_id' => $request->worker_id,
                'profession_id' => $request->profession_id,
                'description' => $request->description,
                'images' => $request->images ?? [],
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
                'scheduled_at' => $request->scheduled_at,
                'urgent' => $request->boolean('urgent'),
                'status' => ServiceRequestStatus::SENT->value,
            ]);

            $this->logEvent($serviceRequest, null, ServiceRequestStatus::SENT->value, $request->user()->id);

            event(new RequestCreated($serviceRequest));

            return $serviceRequest;
        });

        return response()->json([
            'state' => true,
            'msg' => 'Demande créée',
            'data' => $sr->load(['profession', 'worker.user']),
        ]);
    }

    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        $status = $request->query('status');

        if ($user->isWorker()) {
            $worker = $user->worker;
            $query = ServiceRequest::where(function ($q) use ($worker) {
                $q->where('worker_id', $worker->id)
                    ->orWhere(function ($q2) use ($worker) {
                        $q2->whereNull('worker_id')->where('profession_id', $worker->profession_id);
                    });
            });
        } else {
            $query = ServiceRequest::where('user_id', $user->id);
        }

        if ($status) {
            $statuses = explode(',', $status);
            $query->whereIn('status', $statuses);
        }

        $items = $query->with(['user', 'worker.user', 'profession'])
            ->latest()
            ->paginate(20);

        return response()->json([
            'state' => true,
            'data' => $items,
        ]);
    }

    public function show(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        $sr = ServiceRequest::with(['user', 'worker.user', 'profession', 'events.user'])->findOrFail($id);

        $isClient = $request->user()->id === $sr->user_id;
        $worker = $request->user()->worker;
        $isAssignedWorker = $worker && $sr->worker_id === $worker->id;
        $isEligibleBroadcastWorker = $worker && $sr->worker_id === null
            && $sr->profession_id === $worker->profession_id
            && $sr->status === 'sent';

        if (!$isClient && !$isAssignedWorker && !$isEligibleBroadcastWorker) {
            abort(403);
        }

        return response()->json(['state' => true, 'data' => $sr]);
    }

    /**
     * Endpoint unifié pour changer le statut
     */
    public function updateStatus(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'status' => 'required|string',
            'note' => 'nullable|string',
        ]);

        $sr = ServiceRequest::findOrFail($id);
        $user = $request->user();
        $isWorker = $user->isWorker() && $sr->worker_id === $user->worker?->id;
        $isClient = $sr->user_id === $user->id;

        if (!$isWorker && !$isClient) {
            return response()->json(['state' => false, 'msg' => 'Non autorisé'], 403);
        }

        $newStatus = $request->status;
        // Accept client alias: worker_on_the_way => en_route
        if ($newStatus === 'worker_on_the_way') {
            $newStatus = ServiceRequestStatus::EN_ROUTE->value;
        }
        $currentStatus = $sr->status;

        // Empêcher toute modification après un statut terminal.
        if (in_array($currentStatus, [
            ServiceRequestStatus::COMPLETED->value,
            ServiceRequestStatus::CANCELED->value,
            ServiceRequestStatus::REJECTED->value,
        ], true)) {
            return response()->json([
                'state' => false,
                'msg' => 'Modification impossible: demande terminee',
            ], 422);
        }

        // Idempotent: même statut → pas de mise à jour, pas de notification.
        if ($newStatus === $currentStatus) {
            return response()->json([
                'state' => true,
                'msg' => 'Statut mis à jour',
                'data' => $sr->load(['events.user']),
            ]);
        }

        // Vérifier transition valide
        if (!ServiceRequestStatus::canTransition($currentStatus, $newStatus, $isWorker)) {
            return response()->json([
                'state' => false,
                'msg' => "Transition invalide: {$currentStatus} → {$newStatus}",
            ], 422);
        }

        // Set timestamp for this step
        $timestampUpdates = ['status' => $newStatus];
        switch ($newStatus) {
            case ServiceRequestStatus::ACCEPTED->value:
                $timestampUpdates['accepted_at'] = now();
                break;
            case ServiceRequestStatus::EN_ROUTE->value:
                $timestampUpdates['on_the_way_at'] = now();
                break;
            case ServiceRequestStatus::ARRIVED->value:
                $timestampUpdates['arrived_at'] = now();
                break;
            case ServiceRequestStatus::IN_PROGRESS->value:
                $timestampUpdates['started_at'] = now();
                break;
            case ServiceRequestStatus::COMPLETED->value:
                $timestampUpdates['completed_at'] = now();
                break;
        }

        $sr = DB::transaction(function () use ($sr, $timestampUpdates, $currentStatus, $newStatus, $user, $request, $isWorker) {
            $sr->update($timestampUpdates);

            $this->logEvent($sr, $currentStatus, $newStatus, $user->id, $request->note);

            if ($isWorker && $user->worker) {
                if ($newStatus === ServiceRequestStatus::ACCEPTED->value) {
                    $user->worker->update(['busy' => true]);
                } elseif (ServiceRequestStatus::isTerminal($newStatus)) {
                    $user->worker->update(['busy' => false]);
                }
            }

            if ($newStatus === ServiceRequestStatus::ACCEPTED->value) {
                event(new RequestAccepted($sr));
                event(new JobTaken($sr));
            } elseif ($newStatus === ServiceRequestStatus::CANCELED->value) {
                event(new RequestCanceled($sr, $user->id));
            } elseif ($newStatus === ServiceRequestStatus::REJECTED->value) {
                event(new RequestRejectedFinal($sr, $user->id));
            } else {
                event(new RequestStatusChanged($sr, $currentStatus, $newStatus));
            }

            return $sr;
        });

        // Notification uniquement sur vraie transition et statuts cibles.
        $notifiableStatuses = [
            ServiceRequestStatus::EN_ROUTE->value,
            ServiceRequestStatus::ARRIVED->value,
            ServiceRequestStatus::IN_PROGRESS->value,
            ServiceRequestStatus::COMPLETED->value,
        ];

        // Notification push + BDD : uniquement en_route, arrived, in_progress, completed,
        // après commit (dispatch hors transaction ; le job a afterCommit = true).
        if (in_array($newStatus, $notifiableStatuses, true)) {
            $sr->loadMissing(['user', 'worker.user']);

            $recipientUserId = null;
            $recipientAppType = null;

            if ($isWorker) {
                $recipientUserId = $sr->user_id;
                $recipientAppType = 'customer';
            } elseif ($sr->worker?->user?->id) {
                $recipientUserId = $sr->worker->user->id;
                $recipientAppType = 'worker';
            }

            if ($recipientUserId) {
                PushAndStoreNotificationJob::dispatch(
                    userIds: [$recipientUserId],
                    title: 'Mise à jour de la demande',
                    body: 'Statut: '.$newStatus,
                    payload: [
                        'type' => 'request_status_changed',
                        'request_id' => $sr->id,
                        'status' => $newStatus,
                        'deep_link' => "/request/{$sr->id}",
                    ],
                    appType: $recipientAppType,
                    priority: 'normal',
                    channelId: 'request_updates'
                );
            }
        }

        return response()->json([
            'state' => true,
            'msg' => 'Statut mis à jour',
            'data' => $sr->load(['events.user']),
        ]);
    }

    // Méthodes legacy (compatibilité)
    public function cancel(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        return $this->updateStatus($request->merge(['status' => ServiceRequestStatus::CANCELED->value]), $id);
    }

    public function accept(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();

        if (!$user->isWorker() || !$user->worker) {
            return response()->json(['state' => false, 'msg' => 'Non autorisé'], 403);
        }

        try {
            $result = DB::transaction(function () use ($id, $user) {
                $sr = ServiceRequest::query()
                    ->whereKey($id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($sr->status !== ServiceRequestStatus::SENT->value) {
                    return [
                        'ok' => false,
                        'response' => response()->json([
                            'state' => false,
                            'msg' => 'Job already taken',
                        ], 409),
                    ];
                }

                $fromStatus = $sr->status;
                $sr->update([
                    'status' => ServiceRequestStatus::ACCEPTED->value,
                    'worker_id' => $user->worker->id,
                    'accepted_at' => now(),
                ]);

                $this->logEvent($sr, $fromStatus, ServiceRequestStatus::ACCEPTED->value, $user->id);

                $user->worker->update(['busy' => true]);

                event(new RequestAccepted($sr));
                event(new JobTaken($sr));

                return [
                    'ok' => true,
                    'service_request' => $sr,
                ];
            });
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'state' => false,
                'msg' => 'Demande introuvable',
            ], 404);
        }

        if (($result['ok'] ?? false) !== true) {
            return $result['response'];
        }

        /** @var ServiceRequest $serviceRequest */
        $serviceRequest = $result['service_request']->loadMissing('user');

        if ($serviceRequest->user_id) {
            PushAndStoreNotificationJob::dispatch(
                userIds: [$serviceRequest->user_id],
                title: 'Demande acceptée',
                body: 'Votre ouvrier a accepté la mission',
                payload: [
                    'type' => 'job_accepted',
                    'request_id' => $serviceRequest->id,
                    'status' => 'accepted',
                    'deep_link' => "/request/{$serviceRequest->id}",
                    'app_type' => 'customer',
                ],
                appType: 'customer',
                priority: 'high',
                channelId: 'request_updates'
            );
        }

        return response()->json([
            'state' => true,
            'msg' => 'Demande acceptee',
            'data' => $serviceRequest->load(['events.user']),
        ]);
    }

    public function reject(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        return $this->updateStatus($request->merge(['status' => ServiceRequestStatus::REJECTED->value]), $id);
    }

    public function complete(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        return $this->updateStatus($request->merge(['status' => ServiceRequestStatus::COMPLETED->value]), $id);
    }

    /**
     * Logger un event de changement de statut
     */
    private function logEvent(ServiceRequest $sr, ?string $from, string $to, int $userId, ?string $note = null): void
    {
        ServiceRequestEvent::create([
            'service_request_id' => $sr->id,
            'user_id' => $userId,
            'from_status' => $from ?? 'none',
            'to_status' => $to,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}
