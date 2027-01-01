<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Salon;
use App\Models\User;
use App\Services\CaptchaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class RegisterController extends Controller
{
    public function __invoke(Request $request, CaptchaService $captcha): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'username' => ['required', 'string', 'min:4', 'max:255', 'unique:users,username'],
            'name' => ['required', 'string', 'max:255'],
            'salon_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'captcha_key' => ['required', 'string'],
            'captcha_code' => ['required', 'string'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'username.min' => 'Username minimal 4 karakter.',
            'username.unique' => 'Username sudah digunakan.',
            'name.required' => 'Nama pemilik wajib diisi.',
            'salon_name.required' => 'Nama salon wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format alamat email belum benar.',
            'email.unique' => 'Alamat email sudah digunakan.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'address.required' => 'Alamat salon wajib diisi.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
            'captcha_key.required' => 'Kode keamanan (CAPTCHA) belum siap. Muat ulang CAPTCHA.',
            'captcha_code.required' => 'Kode keamanan (CAPTCHA) wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Data registrasi belum valid.',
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

        try {
            $data = $validator->validated();

            $user = DB::transaction(function () use ($data) {
                $user = User::create([
                    'username' => $data['username'],
                    'role' => 'owner',
                    'name' => $data['name'],
                    'salon_name' => $data['salon_name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'],
                    'address' => $data['address'],
                    'password' => $data['password'],
                    'pass' => $data['password'],
                    'flaging' => true,
                ]);

                $salon = Salon::create([
                    'owner_id' => $user->id,
                    'name' => $data['salon_name'],
                    'phone' => $data['phone'],
                    'address' => $data['address'],
                    'is_active' => true,
                ]);

                $user->active_salon_id = $salon->id;
                $user->save();

                return $user->fresh();
            });

            return response()->json([
                'success' => true,
                'message' => 'Registrasi berhasil. Silakan masuk.',
                'data' => [
                    'user' => $user->toFrontendArray(),
                ],
            ], 201);
        } catch (\Throwable $throwable) {
            Log::error('REGISTER ERROR', [
                'message' => $throwable->getMessage(),
                'file' => $throwable->getFile(),
                'line' => $throwable->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Registrasi gagal.',
                'error' => $throwable->getMessage(),
            ], 500);
        }
    }
}
