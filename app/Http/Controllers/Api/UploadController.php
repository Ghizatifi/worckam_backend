<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class UploadController extends Controller
{
    /**
     * POST /uploads - generic single file upload for request/chat media.
     */
    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'file' => 'required|file|max:15360', // 15MB
        ]);

        $file = $request->file('file');
        $mime = $file->getMimeType() ?? '';
        $folder = str_starts_with($mime, 'audio/')
            ? 'uploads/chat/audio'
            : 'uploads/chat/images';
        $path = $file->store($folder, 'public');
        $url = url(\Illuminate\Support\Facades\Storage::disk('public')->url($path));

        return response()->json([
            'state' => true,
            'url' => $url,
            'mime_type' => $mime,
        ]);
    }
}
