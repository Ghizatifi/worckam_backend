<?php

namespace App\Http\Controllers\Api;

use App\Enums\ServiceRequestStatus;
use App\Events\ChatMessageCreated;
use App\Http\Controllers\Controller;
use App\Jobs\PushAndStoreNotificationJob;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ServiceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $items = Conversation::query()
            ->with([
                'customer',
                'request.profession',
                'request.worker.user',
                'lastMessage.sender',
            ])
            ->when(
                $user->isWorker(),
                fn ($query) => $query->where('worker_id', $user->worker?->id),
                fn ($query) => $query->where('customer_id', $user->id),
            )
            ->whereHas('request', function ($query) {
                $query->whereNotIn('status', [
                    ServiceRequestStatus::REJECTED->value,
                    ServiceRequestStatus::CANCELED->value,
                ]);
            })
            ->orderByDesc(
                Message::select('created_at')
                    ->whereColumn('conversation_id', 'conversations.id')
                    ->latest()
                    ->limit(1)
            )
            ->orderByDesc('id')
            ->paginate(20);

        $items->getCollection()->transform(function (Conversation $conversation) {
            return $this->formatConversation($conversation);
        });

        return response()->json([
            'state' => true,
            'data' => $items,
        ]);
    }

    public function requestConversation(Request $request, int $id): JsonResponse
    {
        try {
            $serviceRequest = ServiceRequest::with(['profession', 'worker.user'])->findOrFail($id);

            [$conversation, $meta] = $this->resolveConversationForRequest($request, $serviceRequest, true);

            return response()->json([
                'state' => true,
                'data' => $this->formatConversation($conversation->load([
                    'customer',
                    'request.profession',
                    'request.worker.user',
                    'lastMessage.sender',
                ]), $meta),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json(['state' => false, 'msg' => 'Demande introuvable'], 404);
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('[request_details] GET requests/{id}/conversation failed', [
                'route' => 'GET api/requests/{id}/conversation',
                'request_id' => $id,
                'user_id' => $request->user()?->id,
                'message' => $e->getMessage(),
                'exception' => $e::class,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'state' => false,
                'msg' => 'Impossible de charger la conversation',
            ], 500);
        }
    }

    public function messages(Request $request, int $id): JsonResponse
    {
        $conversation = Conversation::with(['customer', 'request.profession', 'request.worker.user'])->findOrFail($id);
        $meta = $this->authorizeConversationAccess($request, $conversation);

        $afterId = max(0, (int) $request->query('after_id', 0));
        $limit = min(max((int) $request->query('limit', 50), 1), 100);

        $query = $conversation->messages()->with('sender');
        if ($afterId > 0) {
            $query->where('id', '>', $afterId);
        }

        $messages = $query->limit($limit)->get();

        $conversation->messages()
            ->whereNull('read_at')
            ->where('sender_id', '!=', $request->user()->id)
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->update(['read_at' => now()]);

        return response()->json([
            'state' => true,
            'data' => [
                'conversation' => $this->formatConversation($conversation, $meta),
                'messages' => $messages->map(fn (Message $message) => $this->formatMessage($message)),
            ],
        ]);
    }

    public function storeMessage(Request $request, int $id): JsonResponse
    {
        $conversation = Conversation::with(['customer', 'request.profession', 'request.worker.user'])->findOrFail($id);
        $meta = $this->authorizeConversationAccess($request, $conversation);

        if (!$meta['can_send']) {
            return response()->json([
                'state' => false,
                'msg' => $meta['read_only']
                    ? 'Conversation en lecture seule'
                    : 'Chat non disponible pour cette demande',
            ], 422);
        }

        $validated = $request->validate([
            'type' => ['required', Rule::in(['text', 'image', 'audio', 'location'])],
            'text' => 'nullable|string|max:5000',
            'media_url' => 'nullable|string|url|max:2048',
            'audio_duration_ms' => 'nullable|integer|min:0|max:3600000',
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
            'label' => 'nullable|string|max:255',
        ]);

        $type = $validated['type'];

        if ($type === 'text' && blank($validated['text'] ?? null)) {
            return response()->json(['state' => false, 'msg' => 'Le texte est requis'], 422);
        }

        if ($type === 'image' && blank($validated['media_url'] ?? null)) {
            return response()->json(['state' => false, 'msg' => 'L’image est requise'], 422);
        }

        if ($type === 'audio' && blank($validated['media_url'] ?? null)) {
            return response()->json(['state' => false, 'msg' => 'Le fichier audio est requis'], 422);
        }

        if ($type === 'location' && (!isset($validated['lat']) || !isset($validated['lng']))) {
            return response()->json(['state' => false, 'msg' => 'La position est requise'], 422);
        }

        $message = DB::transaction(function () use ($conversation, $request, $validated, $type) {
            $message = Message::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $request->user()->id,
                'type' => $type,
                'text' => $type === 'text' ? trim((string) ($validated['text'] ?? '')) : ($validated['text'] ?? null),
                'media_url' => $validated['media_url'] ?? null,
                'audio_duration_ms' => $type === 'audio' ? ($validated['audio_duration_ms'] ?? null) : null,
                'lat' => $type === 'location' ? ($validated['lat'] ?? null) : null,
                'lng' => $type === 'location' ? ($validated['lng'] ?? null) : null,
                'label' => $type === 'location' ? ($validated['label'] ?? null) : null,
            ])->load('sender');

            event(new ChatMessageCreated($message));

            return $message;
        });

        // Push + BDD pour l’autre participant uniquement, après commit (dispatch hors transaction ; le job a afterCommit = true).
        $conversation->loadMissing('worker.user');

        $senderId = $request->user()->id;
        if ($senderId === $conversation->customer_id) {
            $recipientUserId = $conversation->worker?->user?->id;
            $recipientAppType = 'worker';
        } else {
            $recipientUserId = $conversation->customer_id;
            $recipientAppType = 'customer';
        }

        if ($recipientUserId && $recipientUserId !== $senderId) {
            $rawText = trim((string) ($message->text ?? ''));
            if ($rawText !== '') {
                $notificationBody = Str::limit($rawText, 120);
            } else {
                $notificationBody = match ($message->type) {
                    'image' => 'Vous avez reçu une image',
                    'audio' => 'Vous avez reçu un message vocal',
                    'location' => 'Vous avez reçu une position',
                    default => 'Vous avez reçu un nouveau message',
                };
            }

            $payload = [
                'type' => 'chat_message',
                'conversation_id' => $conversation->id,
                'deep_link' => '/chat/'.$conversation->id,
            ];
            if ($conversation->request_id !== null) {
                $payload['request_id'] = $conversation->request_id;
            }

            PushAndStoreNotificationJob::dispatch(
                userIds: [$recipientUserId],
                title: 'Nouveau message',
                body: $notificationBody,
                payload: $payload,
                appType: $recipientAppType,
                priority: 'high',
                channelId: 'chat_messages_v2'
            );
        }

        return response()->json([
            'state' => true,
            'data' => $this->formatMessage($message),
        ]);
    }

    private function resolveConversationForRequest(Request $request, ServiceRequest $serviceRequest, bool $allowCreate): array
    {
        $meta = $this->conversationMeta($request->user(), $serviceRequest);

        if (!$meta['can_access']) {
            abort(403, 'Conversation non disponible');
        }

        $conversation = Conversation::where('request_id', $serviceRequest->id)->first();

        if (!$conversation && $allowCreate && $meta['can_send']) {
            $conversation = Conversation::create([
                'request_id' => $serviceRequest->id,
                'customer_id' => $serviceRequest->user_id,
                'worker_id' => $serviceRequest->worker_id,
            ]);
        }

        if (!$conversation) {
            abort(404, 'Conversation introuvable');
        }

        return [$conversation, $meta];
    }

    private function authorizeConversationAccess(Request $request, Conversation $conversation): array
    {
        $meta = $this->conversationMeta($request->user(), $conversation->request);

        if (!$meta['can_access']) {
            abort(403, 'Conversation non disponible');
        }

        return $meta;
    }

    private function conversationMeta($user, ServiceRequest $serviceRequest): array
    {
        $worker = $user->worker;
        $isCustomer = $serviceRequest->user_id === $user->id;
        $isAssignedWorker = $worker && $serviceRequest->worker_id === $worker->id;
        $hasAssignedWorker = $serviceRequest->worker_id !== null;
        $isActiveChatStatus = in_array($serviceRequest->status, [
            ServiceRequestStatus::ACCEPTED->value,
            ServiceRequestStatus::EN_ROUTE->value,
            ServiceRequestStatus::ARRIVED->value,
            ServiceRequestStatus::IN_PROGRESS->value,
        ], true);
        $isReadOnlyStatus = $serviceRequest->status === ServiceRequestStatus::COMPLETED->value;

        return [
            'can_access' => ($isCustomer || $isAssignedWorker) && $hasAssignedWorker && ($isActiveChatStatus || $isReadOnlyStatus),
            'can_send' => ($isCustomer || $isAssignedWorker) && $hasAssignedWorker && $isActiveChatStatus,
            'read_only' => ($isCustomer || $isAssignedWorker) && $hasAssignedWorker && $isReadOnlyStatus,
            'request_status' => $serviceRequest->status,
        ];
    }

    private function formatConversation(Conversation $conversation, ?array $meta = null): array
    {
        $meta ??= [
            'can_send' => false,
            'read_only' => false,
            'request_status' => $conversation->request->status,
        ];

        return [
            'id' => $conversation->id,
            'request_id' => $conversation->request_id,
            'customer_id' => $conversation->customer_id,
            'worker_id' => $conversation->worker_id,
            'request_status' => $meta['request_status'],
            'can_send' => $meta['can_send'],
            'read_only' => $meta['read_only'],
            'profession' => $conversation->request->profession ? [
                'id' => $conversation->request->profession->id,
                'name' => $conversation->request->profession->name_fr
                    ?? $conversation->request->profession->name_en
                    ?? $conversation->request->profession->name_ar
                    ?? '',
            ] : null,
            'worker' => $conversation->request->worker && $conversation->request->worker->user ? [
                'id' => $conversation->request->worker->id,
                'name' => $conversation->request->worker->user->name,
                'phone' => $conversation->request->worker->user->phone,
                'image' => $conversation->request->worker->image,
            ] : null,
            'customer' => $conversation->customer ? [
                'id' => $conversation->customer->id,
                'name' => $conversation->customer->name,
                'phone' => $conversation->customer->phone,
            ] : null,
            'last_message' => $conversation->lastMessage ? $this->formatMessage($conversation->lastMessage) : null,
            'created_at' => optional($conversation->created_at)?->toISOString(),
        ];
    }

    private function formatMessage(Message $message): array
    {
        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'sender_id' => $message->sender_id,
            'sender' => $message->sender ? [
                'id' => $message->sender->id,
                'name' => $message->sender->name,
                'phone' => $message->sender->phone,
            ] : null,
            'type' => $message->type,
            'text' => $message->text,
            'media_url' => $message->media_url,
            'audio_duration_ms' => $message->audio_duration_ms,
            'lat' => $message->lat,
            'lng' => $message->lng,
            'label' => $message->label,
            'read_at' => optional($message->read_at)?->toISOString(),
            'created_at' => optional($message->created_at)?->toISOString(),
        ];
    }
}
