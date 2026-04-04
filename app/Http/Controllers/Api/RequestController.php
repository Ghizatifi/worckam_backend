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
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class RequestController extends Controller
{
    /** @var array<string, bool>|null */
    private static ?array $serviceRequestColumnExists = null;

    private function serviceRequestHasColumn(string $column): bool
    {
        if (self::$serviceRequestColumnExists === null) {
            self::$serviceRequestColumnExists = [];
        }
        if (! array_key_exists($column, self::$serviceRequestColumnExists)) {
            self::$serviceRequestColumnExists[$column] = Schema::hasColumn('service_requests', $column);
        }

        return self::$serviceRequestColumnExists[$column];
    }

    /**
     * Titres / corps / priorité FCM pour [request_status_changed] (canal request_updates_v2).
     *
     * @return array{title: string, body: string, priority: string}|null
     */
    private function statusChangePushPresentation(string $newStatus): ?array
    {
        return match ($newStatus) {
            ServiceRequestStatus::EN_ROUTE->value => [
                'title' => 'Ouvrier en route',
                'body' => 'Votre ouvrier est en route.',
                'priority' => 'normal',
            ],
            ServiceRequestStatus::ARRIVED->value => [
                'title' => 'Ouvrier arrivé',
                'body' => 'Votre ouvrier est arrivé.',
                'priority' => 'high',
            ],
            ServiceRequestStatus::IN_PROGRESS->value => [
                'title' => 'Travail commencé',
                'body' => 'L’intervention a commencé.',
                'priority' => 'normal',
            ],
            ServiceRequestStatus::COMPLETED->value => [
                'title' => 'Demande terminée',
                'body' => 'L’intervention est terminée.',
                'priority' => 'high',
            ],
            ServiceRequestStatus::CANCELED->value => [
                'title' => 'Demande annulée',
                'body' => 'La demande a été annulée.',
                'priority' => 'high',
            ],
            ServiceRequestStatus::REJECTED->value => [
                'title' => 'Demande rejetée',
                'body' => 'Votre demande a été rejetée.',
                'priority' => 'high',
            ],
            default => null,
        };
    }

    /**
     * Notifie uniquement l’autre partie (client ↔ ouvrier), jamais l’acteur de la transition.
     */
    private function dispatchRequestStatusChangePush(
        ServiceRequest $sr,
        string $newStatus,
        bool $isWorker,
        int $actorUserId
    ): void {
        $presentation = $this->statusChangePushPresentation($newStatus);
        if ($presentation === null) {
            return;
        }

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

        if (! $recipientUserId || $recipientUserId === $actorUserId) {
            return;
        }

        PushAndStoreNotificationJob::dispatch(
            userIds: [$recipientUserId],
            title: $presentation['title'],
            body: $presentation['body'],
            payload: [
                'type' => 'request_status_changed',
                'request_id' => $sr->id,
                'status' => $newStatus,
                'deep_link' => "/request/{$sr->id}",
            ],
            appType: $recipientAppType,
            priority: $presentation['priority'],
            channelId: 'request_updates_v2'
        );
    }

    /**
     * Ignore les clés de timestamps absentes (migrations non exécutées) pour éviter SQLSTATE "no such column".
     *
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    private function filterServiceRequestUpdatePayload(array $updates): array
    {
        $optionalTimestamps = [
            'accepted_at', 'on_the_way_at', 'arrived_at', 'started_at', 'completed_at', 'scheduled_at',
        ];
        $out = [];
        foreach ($updates as $key => $value) {
            if (in_array($key, $optionalTimestamps, true) && ! $this->serviceRequestHasColumn($key)) {
                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    }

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
        try {
            $sr = ServiceRequest::with(['user', 'worker.user', 'profession', 'events.user'])->findOrFail($id);

            $isClient = $request->user()->id === $sr->user_id;
            $worker = $request->user()->worker;
            $isAssignedWorker = $worker && $sr->worker_id === $worker->id;
            $isEligibleBroadcastWorker = $worker && $sr->worker_id === null
                && $sr->profession_id === $worker->profession_id
                && $sr->status === 'sent';

            if (! $isClient && ! $isAssignedWorker && ! $isEligibleBroadcastWorker) {
                abort(403);
            }

            return response()->json(['state' => true, 'data' => $sr]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json(['state' => false, 'msg' => 'Demande introuvable'], 404);
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('[request_details] GET requests/{id} failed', [
                'route' => 'GET api/requests/{id}',
                'request_id' => $id,
                'user_id' => $request->user()?->id,
                'message' => $e->getMessage(),
                'exception' => $e::class,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'state' => false,
                'msg' => 'Impossible de charger la demande',
            ], 500);
        }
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

        try {
            $sr = ServiceRequest::findOrFail($id);
            $user = $request->user();
            $isWorker = $user->isWorker() && $sr->worker_id === $user->worker?->id;
            $isClient = $sr->user_id === $user->id;

            if (! $isWorker && ! $isClient) {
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
            if (! ServiceRequestStatus::canTransition($currentStatus, $newStatus, $isWorker)) {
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

            $timestampUpdates = $this->filterServiceRequestUpdatePayload($timestampUpdates);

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

            // Push + BDD : vraie transition uniquement (déjà filtré ci-dessus), autre participant seulement,
            // après commit (dispatch hors transaction ; le job a afterCommit = true).
            $this->dispatchRequestStatusChangePush($sr, $newStatus, $isWorker, $user->id);

            return response()->json([
                'state' => true,
                'msg' => 'Statut mis à jour',
                'data' => $sr->load(['events.user']),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json(['state' => false, 'msg' => 'Demande introuvable'], 404);
        } catch (Throwable $e) {
            Log::error('[request_details] PATCH requests/{id}/status failed', [
                'route' => 'PATCH api/requests/{id}/status',
                'request_id' => $id,
                'user_id' => $request->user()?->id,
                'payload' => $request->only(['status', 'note']),
                'message' => $e->getMessage(),
                'exception' => $e::class,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'state' => false,
                'msg' => 'Erreur lors de la mise à jour du statut',
            ], 500);
        }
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
                $sr->update($this->filterServiceRequestUpdatePayload([
                    'status' => ServiceRequestStatus::ACCEPTED->value,
                    'worker_id' => $user->worker->id,
                    'accepted_at' => now(),
                ]));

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
        } catch (Throwable $e) {
            Log::error('[request_details] POST requests/{id}/accept failed', [
                'route' => 'POST api/requests/{id}/accept',
                'request_id' => $id,
                'user_id' => $user->id,
                'message' => $e->getMessage(),
                'exception' => $e::class,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'state' => false,
                'msg' => 'Erreur lors de l\'acceptation de la demande',
            ], 500);
        }

        if (($result['ok'] ?? false) !== true) {
            return $result['response'];
        }

        /** @var ServiceRequest $serviceRequest */
        $serviceRequest = $result['service_request']->loadMissing('user');

        // Push + BDD : géré par [NotifyRequestAccepted] sur [RequestAccepted] (listener synchrone après commit).
        // Évite le doublon avec [PushAndStoreNotificationJob] (file) qui ne s’exécutait pas sans worker.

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
