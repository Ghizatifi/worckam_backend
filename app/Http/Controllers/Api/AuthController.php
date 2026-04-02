<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OtpCode;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function sendOtp(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate(['phone' => 'required|string']);

        $phone = $this->normalizePhone($request->phone);
        $code = config('app.env') === 'local' ? '1234' : (string) random_int(1000, 9999);

        OtpCode::where('phone', $phone)->delete();
        OtpCode::create([
            'phone' => $phone,
            'code' => $code,
            'expires_at' => now()->addMinutes(10),
        ]);

        // TODO: En production, envoyer SMS via Twilio/etc.
        return response()->json([
            'state' => true,
            'msg' => config('app.env') === 'local' ? "Code démo: $code" : 'Code envoyé',
        ]);
    }

    public function verify(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'phone' => 'required|string',
            'code' => 'required|string',
            'name' => 'nullable|string',
            'password' => 'required|string|min:6',
            'role' => 'nullable|in:customer,worker',
        ]);

        $phone = $this->normalizePhone($request->phone);

        $otp = OtpCode::where('phone', $phone)
            ->where('code', $request->code)
            ->where('expires_at', '>', now())
            ->first();

        if (!$otp) {
            return response()->json(['state' => false, 'msg' => 'Code invalide ou expiré'], 422);
        }

        $otp->delete();

        $user = User::where('phone', $phone)->first();

        if (!$user) {
            $user = User::create([
                'name' => $request->name ?? 'User',
                'phone' => $phone,
                'email' => $phone . '@worckam.local',
                'password' => $request->password,
                'role' => $request->role ?? 'customer',
            ]);

            if ($user->role === 'worker') {
                Worker::create([
                    'user_id' => $user->id,
                    'profession_id' => 1,
                ]);
            }
        } else {
            if (!\Illuminate\Support\Facades\Hash::check($request->password, $user->password)) {
                return response()->json(['state' => false, 'msg' => 'Mot de passe incorrect'], 422);
            }
        }

        $token = $user->createToken('worckam')->plainTextToken;

        return response()->json([
            'state' => true,
            'msg' => 'OK',
            'data' => [
                'user' => $user->load('worker.profession'),
                'token' => $token,
                'role' => $user->role,
            ],
        ]);
    }

    public function logout(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['state' => true]);
    }

    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '966' . substr($phone, 1);
        }
        return $phone;
    }
}
