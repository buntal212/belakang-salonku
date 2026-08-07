<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class RegisterController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'username' => ['required', 'string', 'min:4', 'max:255', 'unique:users,username'],
            'name' => ['required', 'string', 'max:255'],
            'salon_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'username.min' => 'Username minimal 4 karakter.',
            'username.unique' => 'Username sudah digunakan.',
            'name.required' => 'Nama lengkap owner wajib diisi.',
            'salon_name.required' => 'Nama salon wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email belum benar.',
            'email.unique' => 'Alamat email sudah digunakan.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'address.required' => 'Alamat salon wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Data registrasi belum valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $data = $validator->validated();

            $user = DB::transaction(fn () => User::create([
                'username' => $data['username'],
                'name' => $data['name'],
                'salon_name' => $data['salon_name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'password' => $data['password'],
                'pass' => $data['password'],
                'flaging' => true,
            ]));

            return response()->json([
                'success' => true,
                'message' => 'Registrasi berhasil. Silakan masuk.',
                'data' => [
                    'user' => $user,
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
