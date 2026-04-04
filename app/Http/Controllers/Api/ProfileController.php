<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ProfileController extends Controller
{
    public function show(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user()->load('worker.profession');
        
        // Si c'est un worker, enrichir avec les stats
        if ($user->isWorker() && $user->worker) {
            $worker = $user->worker;
            
            // Compter les demandes "sent" (nouvelles) pour ce worker:
            // - direct: worker_id = this worker
            // - broadcast: worker_id null ET profession correspond
            $pendingCount = \App\Models\ServiceRequest::where('status', 'sent')
                ->where(function ($q) use ($worker) {
                    $q->where('worker_id', $worker->id)
                        ->orWhere(function ($q2) use ($worker) {
                            $q2->whereNull('worker_id')->where('profession_id', $worker->profession_id);
                        });
                })
                ->count();
            
            // Compter les jobs aujourd'hui (accepted, en_route, arrived, in_progress)
            $todayCount = \App\Models\ServiceRequest::where('worker_id', $worker->id)
                ->whereIn('status', ['accepted', 'en_route', 'arrived', 'in_progress'])
                ->whereDate('created_at', today())
                ->count();
            
            // Calculer rating moyen (placeholder - à implémenter avec table reviews)
            $rating = 4.5; // TODO: calculer depuis table reviews/ratings
            
            $data = [
                'id' => $user->id,
                'full_name' => $user->name,
                'name' => $user->name,
                'phone' => $user->phone,
                'image' => $worker->image,
                'avatar_url' => $worker->image,
                'profession' => $worker->profession?->name,
                'is_available' => $worker->visible && !$worker->busy,
                'available' => $worker->visible && !$worker->busy,
                'rating' => $rating,
                'pending_requests_count' => $pendingCount,
                'jobs_today_count' => $todayCount,
            ];
            
            return response()->json(['state' => true, 'data' => $data]);
        }
        
        // Pour les clients, retour simple
        return response()->json(['state' => true, 'data' => $user]);
    }

    public function update(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        $user->update($request->only(['name', 'phone']));
        if ($request->filled('password')) {
            $user->update(['password' => $request->password]);
        }
        return response()->json(['state' => true, 'data' => $user]);
    }

    public function updateLocation(Request $request): \Illuminate\Http\JsonResponse
    {
        // Alias courants côté mobile : lat / lng
        $lat = $request->input('latitude', $request->input('lat'));
        $lng = $request->input('longitude', $request->input('lng'));

        $validated = validator(
            ['latitude' => $lat, 'longitude' => $lng],
            [
                'latitude' => 'required|numeric|between:-90,90',
                'longitude' => 'required|numeric|between:-180,180',
            ]
        )->validate();

        $user = $request->user();
        $worker = $user->worker;
        if (!$worker) {
            return response()->json(['state' => false, 'msg' => 'Not a worker'], 403);
        }

        $worker->update([
            'latitude' => (float) $validated['latitude'],
            'longitude' => (float) $validated['longitude'],
        ]);
        $worker->refresh();

        Log::info('worker.location.updated', [
            'user_id' => $user->id,
            'worker_id' => $worker->id,
            'latitude' => $worker->latitude,
            'longitude' => $worker->longitude,
        ]);

        return response()->json([
            'state' => true,
            'data' => [
                'latitude' => (float) $worker->latitude,
                'longitude' => (float) $worker->longitude,
            ],
        ]);
    }

    public function updateVisibility(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate(['visible' => 'required|boolean']);
        $worker = $request->user()->worker;
        if (!$worker) {
            return response()->json(['state' => false, 'msg' => 'Not a worker'], 403);
        }
        $worker->update(['visible' => $request->boolean('visible')]);
        return response()->json(['state' => true, 'data' => $worker]);
    }
}
