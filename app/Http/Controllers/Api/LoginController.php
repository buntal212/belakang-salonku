<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CaptchaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class LoginController extends Controller
{
    public function __invoke(Request $request, CaptchaService $captcha): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
            'captcha_key' => ['required', 'string'],
            'captcha_code' => ['required', 'string'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
            'captcha_key.required' => 'Kode keamanan (CAPTCHA) belum siap. Muat ulang CAPTCHA.',
            'captcha_code.required' => 'Kode keamanan (CAPTCHA) wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Data login belum lengkap.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (! $captcha->verify($request->input('captcha_key'), $request->input('captcha_code'))) {
            return response()->json([
                'success' => false,
                'message' => 'Kode keamanan (CAPTCHA) salah atau sudah kedaluwarsa.',
                'errors' => [
                    'captcha_code' => ['Kode keamanan (CAPTCHA) salah atau sudah kedaluwarsa.'],
                ],
            ], 422);
        }

        $user = User::where('username', $request->username)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Username atau kata sandi salah.',
            ], 401);
        }

        if (! $user->flaging) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda sedang tidak aktif.',
            ], 403);
        }

        if (! $user->isSuperAdmin()) {
            $salon = $user->currentSalon();

            // Jika owner punya beberapa cabang dan cabang aktif sedang nonaktif/habis, pilih cabang lain yang masih aktif
            if ($user->isOwner() && (! $salon || ! $salon->hasActiveSubscription())) {
                $activeBranch = $user->ownedSalons()
                    ->where('is_active', true)
                    ->where('subscription_ends_at', '>', now())
                    ->orderBy('id')
                    ->first();

                if ($activeBranch) {
                    $user->active_salon_id = $activeBranch->id;
                    $user->save();
                    $salon = $activeBranch;
                }
            }

            if ($salon && ! $salon->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'Salon sedang dinonaktifkan oleh administrator.',
                    'code' => 'SALON_INACTIVE',
                ], 403);
            }

            if (! $user->hasActiveSubscription()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Masa aktif salon telah berakhir.',
                    'code' => 'SUBSCRIPTION_EXPIRED',
                    'expired_at' => ($salon?->subscription_ends_at ?? $user->subscription_ends_at)?->toIso8601String(),
                ], 403);
            }
        }

        $user->tokens()->delete();
        $token = $user->createToken('salonku-auth')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'user' => $user->fresh()->toFrontendArray(),
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ]);
    }
}
