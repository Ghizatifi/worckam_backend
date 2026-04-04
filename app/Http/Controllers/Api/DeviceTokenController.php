<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DeviceTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => 'required|string|max:1024',
            'platform' => 'nullable|in:android,ios',
            'app_type' => 'nullable|in:customer,worker',
        ]);

        $attributes = [
            'user_id' => $request->user()->id,
            'last_seen_at' => now(),
        ];

        foreach (['platform', 'app_type'] as $field) {
            if (array_key_exists($field, $validated)) {
                $attributes[$field] = $validated[$field];
            }
        }

        $deviceToken = DeviceToken::updateOrCreate(
            ['token' => $validated['token']],
            $attributes,
        );

        $t = $validated['token'];
        $preview = strlen($t) > 12 ? substr($t, 0, 6).'…'.substr($t, -4) : $t;
        Log::info('[devices] token enregistré', [
            'user_id' => $request->user()->id,
            'platform' => $deviceToken->platform,
            'app_type' => $deviceToken->app_type,
            'token_preview' => $preview,
        ]);

        return response()->json([
            'state' => true,
            'msg' => 'Token appareil enregistré',
            'data' => [
                'id' => $deviceToken->id,
                'platform' => $deviceToken->platform,
                'app_type' => $deviceToken->app_type,
                'last_seen_at' => optional($deviceToken->last_seen_at)?->toISOString(),
            ],
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => 'required|string|max:1024',
        ]);

        DeviceToken::query()
            ->where('user_id', $request->user()->id)
            ->where('token', $validated['token'])
            ->delete();

        return response()->json([
            'state' => true,
            'msg' => 'Token appareil supprimé',
        ]);
    }
}
