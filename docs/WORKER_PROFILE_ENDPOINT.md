# Backend - Worker Profile Endpoint

## ✅ Changements Implémentés

### Routes (`routes/api.php`)

**Avant**:
```php
Route::post('profile', [ProfileController::class, 'show']);
```

**Après**:
```php
Route::match(['get', 'post'], 'profile', [ProfileController::class, 'show']);
```

**Raison**: Le client Flutter utilise `GET /api/profile` (standard REST). Maintenant le endpoint accepte les deux méthodes pour compatibilité.

---

### Controller (`app/Http/Controllers/Api/ProfileController.php`)

**Méthode `show()` enrichie pour workers**:

```php
public function show(Request $request): \Illuminate\Http\JsonResponse
{
    $user = $request->user()->load('worker.profession');
    
    if ($user->isWorker() && $user->worker) {
        $worker = $user->worker;
        
        // Stats calculées
        $pendingCount = ServiceRequest::where('profession_id', $worker->profession_id)
            ->where('status', 'pending')
            ->count();
        
        $todayCount = ServiceRequest::where('worker_id', $user->id)
            ->whereIn('status', ['accepted', 'in_progress'])
            ->whereDate('created_at', today())
            ->count();
        
        $rating = 4.5; // TODO: calculer depuis reviews
        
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
    
    // Client simple
    return response()->json(['state' => true, 'data' => $user]);
}
```

---

## 📊 Nouvelle Response (Worker)

**Requête**:
```http
GET /api/profile
Authorization: Bearer {token}
```

**Réponse** (200 OK):
```json
{
  "state": true,
  "data": {
    "id": 123,
    "full_name": "Ahmed Mansouri",
    "name": "Ahmed Mansouri",
    "phone": "+212600123456",
    "image": "uploads/workers/avatar.jpg",
    "avatar_url": "uploads/workers/avatar.jpg",
    "profession": "Plombier",
    "is_available": true,
    "available": true,
    "rating": 4.5,
    "pending_requests_count": 8,
    "jobs_today_count": 2
  }
}
```

**Mapping Flutter** (`WorkerMe.fromJson`):
- ✅ `id` → id
- ✅ `full_name` / `name` → fullName
- ✅ `phone` → phone
- ✅ `image` / `avatar_url` → avatarUrl
- ✅ `profession` → profession
- ✅ `is_available` / `available` → isAvailable
- ✅ `rating` → rating
- ✅ `pending_requests_count` → pendingRequestsCount
- ✅ `jobs_today_count` → jobsTodayCount

---

## ⚠️ TODO Backend (Futures)

### 1. Table `reviews` pour ratings réels
```sql
CREATE TABLE reviews (
    id BIGINT PRIMARY KEY,
    service_request_id BIGINT,
    worker_id BIGINT,
    customer_id BIGINT,
    rating DECIMAL(2,1),
    comment TEXT,
    created_at TIMESTAMP
);
```

Puis calculer rating:
```php
$rating = \DB::table('reviews')
    ->where('worker_id', $user->id)
    ->avg('rating') ?? 0;
```

### 2. Optimiser `pending_requests_count`
Actuellement: compte TOUTES les demandes pending pour la profession.  
Amélioration: filtrer par distance/radius du worker.

```php
$pendingCount = ServiceRequest::where('profession_id', $worker->profession_id)
    ->where('status', 'pending')
    ->whereRaw("
        (6371 * acos(
            cos(radians(?)) * cos(radians(latitude)) *
            cos(radians(longitude) - radians(?)) +
            sin(radians(?)) * sin(radians(latitude))
        )) <= ?
    ", [$worker->latitude, $worker->longitude, $worker->latitude, $worker->radius_km])
    ->count();
```

### 3. Cache pour performances
```php
Cache::remember("worker_{$user->id}_stats", 300, function () use ($user, $worker) {
    // ... calculs stats ...
});
```

---

## 🧪 Test

**Via Postman/Insomnia**:
```
GET http://127.0.0.1:8000/api/profile
Headers:
  Authorization: Bearer {token_worker}
  Accept: application/json
```

**Vérifier**:
- ✅ Status 200
- ✅ `state: true`
- ✅ `data.is_available` présent
- ✅ `data.rating` présent
- ✅ `data.pending_requests_count` présent
- ✅ `data.jobs_today_count` présent

---

## 🔄 Compatibilité

- ✅ Ancien code client (POST) continue de fonctionner
- ✅ Nouveau code Flutter (GET) fonctionne
- ✅ Réponse différenciée worker vs customer
- ✅ Pas de breaking change

---

**Fichiers modifiés**:
1. `routes/api.php` - Route GET|POST profile
2. `app/Http/Controllers/Api/ProfileController.php` - Enrichissement worker stats
