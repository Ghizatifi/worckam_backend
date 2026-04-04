<?php

namespace App\Models;

use App\Casts\SafeDatetime;
use App\Casts\SafeJsonArray;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServiceRequest extends Model
{
    protected $table = 'service_requests';

    protected $fillable = [
        'user_id', 'worker_id', 'profession_id', 'description', 'images',
        'latitude', 'longitude', 'scheduled_at', 'urgent', 'status',
        'accepted_at', 'on_the_way_at', 'arrived_at', 'started_at', 'completed_at',
    ];

    protected $casts = [
        'images' => SafeJsonArray::class,
        'scheduled_at' => SafeDatetime::class,
        'urgent' => 'boolean',
        'accepted_at' => SafeDatetime::class,
        'on_the_way_at' => SafeDatetime::class,
        'arrived_at' => SafeDatetime::class,
        'started_at' => SafeDatetime::class,
        'completed_at' => SafeDatetime::class,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function profession(): BelongsTo
    {
        return $this->belongsTo(Profession::class);
    }

    public function events(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ServiceRequestEvent::class)->orderBy('created_at');
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class, 'request_id');
    }
}
