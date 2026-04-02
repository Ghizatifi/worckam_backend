<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Profession;
use Illuminate\Http\Request;

class ProfessionController extends Controller
{
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        $lang = $request->header('Accept-Language', 'ar');
        $professions = Profession::all()->map(fn ($p) => [
            'id' => $p->id,
            'name' => $p->{"name_$lang"} ?? $p->name_ar ?? $p->name_en ?? $p->slug,
            'slug' => $p->slug,
        ]);

        return response()->json(['state' => true, 'data' => $professions]);
    }
}
