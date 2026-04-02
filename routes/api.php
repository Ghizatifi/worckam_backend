<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProfessionController;
use App\Http\Controllers\Api\WorkerController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\RequestController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\UploadController;

// Public
Route::post('auth/send-otp', [AuthController::class, 'sendOtp']);
Route::post('auth/verify', [AuthController::class, 'verify']);

Route::get('professions', [ProfessionController::class, 'index']);
Route::post('workers/search', [WorkerController::class, 'search']);
Route::get('workers/{id}', [WorkerController::class, 'show']);

// Protected
Route::middleware('auth:sanctum')->group(function () {
    Route::get('user', fn (Request $r) => $r->user());
    Route::post('auth/logout', [AuthController::class, 'logout']);

    Route::match(['get', 'post'], 'profile', [ProfileController::class, 'show']);
    Route::put('profile', [ProfileController::class, 'update']);

    Route::post('uploads', [UploadController::class, 'store']);
    Route::post('devices/token', [DeviceTokenController::class, 'store']);
    Route::delete('devices/token', [DeviceTokenController::class, 'destroy']);
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('notifications/{id}/read', [NotificationController::class, 'read']);
    Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
    Route::get('conversations', [ConversationController::class, 'index']);
    Route::get('conversations/{id}/messages', [ConversationController::class, 'messages']);
    Route::post('conversations/{id}/messages', [ConversationController::class, 'storeMessage']);
    Route::post('requests', [RequestController::class, 'store']);
    Route::get('requests', [RequestController::class, 'index']);
    Route::get('requests/{id}', [RequestController::class, 'show']);
    Route::get('requests/{id}/conversation', [ConversationController::class, 'requestConversation']);
    Route::patch('requests/{id}/status', [RequestController::class, 'updateStatus']);
    Route::post('requests/{id}/cancel', [RequestController::class, 'cancel']);

    // Worker
    Route::post('worker/update-location', [ProfileController::class, 'updateLocation']);
    Route::post('worker/visibility', [ProfileController::class, 'updateVisibility']);
    Route::post('requests/{id}/accept', [RequestController::class, 'accept']);
    Route::post('requests/{id}/reject', [RequestController::class, 'reject']);
    Route::post('requests/{id}/complete', [RequestController::class, 'complete']);
});
