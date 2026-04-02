<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkerController extends Controller
{
    /**
     * Haversine distance in km.
     */
    private static function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371;
        $lat1 = deg2rad($lat1);
        $lng1 = deg2rad($lng1);
        $lat2 = deg2rad($lat2);
        $lng2 = deg2rad($lng2);
        return $earth * acos(cos($lat1) * cos($lat2) * cos($lng2 - $lng1) + sin($lat1) * sin($lat2));
    }

    public function search(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'profession_id' => 'required|exists:professions,id',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'radius_km' => 'nullable|numeric|min:1|max:50000',
        ]);

        $lat = (float) ($request->latitude ?? 24.7136);
        $lng = (float) ($request->longitude ?? 46.6753);
        $radiusKm = (float) ($request->radius_km ?? config('app.search_radius_km', 50));

        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        if ($isSqlite) {
            // SQLite n'a pas acos/cos/sin/radians : on calcule la distance en PHP
            $query = Worker::where('profession_id', $request->profession_id)
                ->where('visible', true)
                ->where('busy', false)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->with(['user:id,name,phone', 'profession:id,name_ar,name_fr,name_en,slug']);

            $workers = $query->get()->map(function ($w) use ($lat, $lng) {
                $w->distance = self::haversineKm($lat, $lng, (float) $w->latitude, (float) $w->longitude);
                return $w;
            })->filter(fn ($w) => $w->distance <= $radiusKm)->sortBy('distance')->take(20)->values();
        } else {
            $workers = Worker::where('profession_id', $request->profession_id)
                ->where('visible', true)
                ->where('busy', false)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->selectRaw("*, ( 6371 * acos( cos( radians(?) ) * cos( radians( latitude ) ) * cos( radians( longitude ) - radians(?) ) + sin( radians(?) ) * sin( radians( latitude ) ) ) ) AS distance", [$lat, $lng, $lat])
                ->having('distance', '<=', $radiusKm)
                ->orderBy('distance')
                ->with(['user:id,name,phone', 'profession:id,name_ar,name_fr,name_en,slug'])
                ->limit(20)
                ->get();
        }

        $data = $workers->map(fn ($w) => [
            'id' => $w->id,
            'user_id' => $w->user_id,
            'name' => $w->user?->name,
            'phone' => $w->user?->phone,
            'profession' => $w->profession?->name_ar ?? $w->profession?->name_fr,
            'latitude' => $w->latitude,
            'longitude' => $w->longitude,
            'image' => $w->image,
            'distance' => round($w->distance ?? 0, 2),
        ]);

        return response()->json(['state' => true, 'data' => ['data' => $data]]);
    }

    public function show(int $id): \Illuminate\Http\JsonResponse
    {
        $worker = Worker::with(['user', 'profession'])->findOrFail($id);
        return response()->json([
            'state' => true,
            'data' => $worker,
        ]);
    }
}
