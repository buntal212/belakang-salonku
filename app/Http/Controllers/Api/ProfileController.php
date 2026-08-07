<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Data pengguna berhasil diambil.',
            'data' => [
                'user' => $request->user(),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    public function updateReceiptSettings(Request $request): JsonResponse
    {
        abort_if($request->user()->username === 'sa', 403, 'Pengaturan struk hanya untuk akun salon.');

        $validated = $request->validate([
            'receipt_footer_title' => ['required', 'string', 'max:100'],
            'receipt_footer_message' => ['nullable', 'string', 'max:255'],
        ]);

        $request->user()->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Pengaturan struk berhasil disimpan.',
            'data' => ['user' => $request->user()->fresh()],
        ]);
    }
}
