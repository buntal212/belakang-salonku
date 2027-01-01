<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Salon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Data pengguna berhasil diambil.',
            'data' => [
                'user' => $request->user()->toFrontendArray(),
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
        $user = $request->user();
        abort_if($user->isKasir(), 403, 'Pengaturan struk hanya untuk pemilik salon atau super admin.');

        $validated = $request->validate([
            'receipt_footer_title' => ['required', 'string', 'max:100'],
            'receipt_footer_message' => ['nullable', 'string', 'max:255'],
        ]);

        $salon = $user->currentSalon();
        abort_unless($salon, 422, 'Pilih salon terlebih dahulu melalui menu Data Salon.');

        $salon->update($validated);
        if ($salon->owner) {
            $salon->owner->update($validated);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengaturan struk berhasil disimpan.',
            'data' => ['user' => $user->fresh()->toFrontendArray()],
        ]);
    }

    public function updateSalonIdentity(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->isKasir(), 403, 'Pengaturan identitas salon hanya untuk pemilik salon atau super admin.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:500'],
            'receipt_footer_title' => ['nullable', 'string', 'max:100'],
            'receipt_footer_message' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        $salon = $user->currentSalon();
        abort_unless($salon, 422, 'Pilih salon terlebih dahulu melalui menu Data Salon.');

        $updates = [
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'address' => $validated['address'],
            'receipt_footer_title' => $validated['receipt_footer_title'] ?: 'Terima kasih',
            'receipt_footer_message' => $validated['receipt_footer_message'] ?? '',
        ];

        $disk = Storage::disk('public');

        if ($request->boolean('remove_logo') && ! $request->hasFile('logo')) {
            if ($salon->logo_path && $disk->exists($salon->logo_path)) {
                $disk->delete($salon->logo_path);
            }
            $updates['logo_path'] = null;
        }

        if ($request->hasFile('logo')) {
            if ($salon->logo_path && $disk->exists($salon->logo_path)) {
                $disk->delete($salon->logo_path);
            }
            $updates['logo_path'] = $request->file('logo')->store('salon-logos', 'public');
        }

        $salon->update($updates);
        $salon->touch();

        if ($salon->owner) {
            $salon->owner->update([
                'salon_name' => $updates['name'],
                'phone' => $updates['phone'],
                'address' => $updates['address'],
                'receipt_footer_title' => $updates['receipt_footer_title'],
                'receipt_footer_message' => $updates['receipt_footer_message'],
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Identitas salon berhasil disimpan.',
            'data' => [
                'user' => $user->fresh()->toFrontendArray(),
            ],
        ]);
    }

    public function showSalonLogo(Salon $salon): BinaryFileResponse
    {
        $disk = Storage::disk('public');
        abort_unless($salon->logo_path && $disk->exists($salon->logo_path), 404);

        return response()->file($disk->path($salon->logo_path), [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
