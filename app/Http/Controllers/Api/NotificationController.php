<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        $items = $request->user()
            ->notifications()
            ->latest()
            ->paginate($perPage);

        $items->getCollection()->transform(
            fn (DatabaseNotification $notification) => $this->formatNotification($notification)
        );

        return response()->json([
            'state' => true,
            'data' => $items,
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json([
            'state' => true,
            'data' => [
                'count' => $request->user()->unreadNotifications()->count(),
            ],
        ]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        /** @var DatabaseNotification $notification */
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        return response()->json([
            'state' => true,
            'msg' => 'Notification marquée comme lue',
            'data' => $this->formatNotification($notification->fresh()),
        ]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json([
            'state' => true,
            'msg' => 'Toutes les notifications sont lues',
        ]);
    }

    private function formatNotification(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->data['type'] ?? $notification->type,
            'title' => $notification->data['title'] ?? null,
            'body' => $notification->data['body'] ?? null,
            'deep_link' => $notification->data['deep_link'] ?? null,
            'data' => $notification->data['data'] ?? [],
            'read_at' => optional($notification->read_at)?->toISOString(),
            'created_at' => optional($notification->created_at)?->toISOString(),
        ];
    }
}
