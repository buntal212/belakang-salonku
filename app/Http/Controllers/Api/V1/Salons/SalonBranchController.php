<?php

namespace App\Http\Controllers\Api\V1\Salons;

use App\Http\Controllers\Controller;
use App\Models\Salon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalonBranchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403, 'Hanya pemilik salon yang dapat mengelola cabang.');

        $salons = $user->ownedSalons()
            ->withCount(['staff', 'pelayananSalons', 'cashierPayments'])
            ->orderBy('id')
            ->get()
            ->map(fn (Salon $salon) => $this->formatBranch($salon, $user->currentSalon()?->id));

        return response()->json([
            'success' => true,
            'data' => [
                'salons' => $salons,
                'active_salon_id' => $user->currentSalon()?->id,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403, 'Hanya pemilik salon yang dapat menambah cabang.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string'],
        ], [
            'name.required' => 'Nama cabang salon wajib diisi.',
            'phone.required' => 'Nomor telepon cabang wajib diisi.',
            'address.required' => 'Alamat cabang salon wajib diisi.',
        ]);

        // Cabang baru mewarisi sisa masa aktif dari cabang aktif owner (jika masih aktif)
        $current = $user->currentSalon();
        $hasActiveSub = $current?->subscription_ends_at?->isFuture() ?? false;

        $salon = Salon::create([
            'owner_id' => $user->id,
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'address' => $validated['address'],
            'receipt_footer_title' => $current?->receipt_footer_title ?? 'Terima kasih',
            'receipt_footer_message' => $current?->receipt_footer_message ?? 'Silakan datang kembali',
            'is_active' => true,
            'subscription_started_at' => $hasActiveSub ? $current->subscription_started_at : null,
            'subscription_ends_at' => $hasActiveSub ? $current->subscription_ends_at : null,
        ]);

        $salon->loadCount(['staff', 'pelayananSalons', 'cashierPayments']);

        return response()->json([
            'success' => true,
            'message' => 'Cabang salon berhasil ditambahkan.',
            'data' => [
                'salon' => $this->formatBranch($salon, $user->currentSalon()?->id),
                'user' => $user->fresh()->toFrontendArray(),
            ],
        ], 201);
    }

    public function update(Request $request, Salon $salon): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isOwner() && $salon->owner_id === $user->id, 403, 'Anda tidak berhak mengubah cabang salon ini.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string'],
        ], [
            'name.required' => 'Nama cabang salon wajib diisi.',
            'phone.required' => 'Nomor telepon cabang wajib diisi.',
            'address.required' => 'Alamat cabang salon wajib diisi.',
        ]);

        $salon->update($validated);
        $salon->loadCount(['staff', 'pelayananSalons', 'cashierPayments']);

        return response()->json([
            'success' => true,
            'message' => 'Data cabang salon berhasil diperbarui.',
            'data' => [
                'salon' => $this->formatBranch($salon, $user->currentSalon()?->id),
                'user' => $user->fresh()->toFrontendArray(),
            ],
        ]);
    }

    public function switchBranch(Request $request, Salon $salon): JsonResponse
    {
        $user = $request->user();
        $isSuperAdmin = $user->isSuperAdmin();

        abort_unless(
            $isSuperAdmin || ($user->isOwner() && $salon->owner_id === $user->id),
            403,
            'Anda tidak memiliki akses ke cabang salon ini.',
        );

        if (! $isSuperAdmin && ! $salon->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Cabang salon ini sedang dinonaktifkan oleh administrator.',
            ], 403);
        }

        if (! $isSuperAdmin && ! $salon->hasActiveSubscription()) {
            return response()->json([
                'success' => false,
                'message' => 'Masa aktif cabang salon ini telah berakhir. Hubungi administrator untuk perpanjangan.',
            ], 403);
        }

        $user->active_salon_id = $salon->id;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => "Berhasil beralih ke {$salon->name}.",
            'data' => [
                'user' => $user->fresh()->toFrontendArray(),
            ],
        ]);
    }

    public function clearActive(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin(), 403, 'Hanya super admin yang dapat melihat semua salon.');

        $user->active_salon_id = null;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Menampilkan data dari semua salon.',
            'data' => [
                'user' => $user->fresh()->toFrontendArray(),
            ],
        ]);
    }

    private function formatBranch(Salon $salon, ?int $activeSalonId): array
    {
        return [
            'id' => $salon->id,
            'name' => $salon->name,
            'salon_name' => $salon->name,
            'phone' => $salon->phone,
            'address' => $salon->address,
            'is_active' => $salon->is_active,
            'is_current' => $salon->id === $activeSalonId,
            'staff_count' => (int) ($salon->staff_count ?? 0),
            'services_count' => (int) ($salon->pelayanan_salons_count ?? 0),
            'payments_count' => (int) ($salon->cashier_payments_count ?? 0),
            'subscription_started_at' => $salon->subscription_started_at?->toIso8601String(),
            'subscription_ends_at' => $salon->subscription_ends_at?->toIso8601String(),
        ];
    }
}
