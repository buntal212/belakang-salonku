<?php

namespace App\Http\Controllers\Api\V1\DataSalon;

use App\Http\Controllers\Controller;
use App\Models\Salon;
use App\Models\SubscriptionPayment;
use App\Services\Udev\UdevBillingClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DataSalonController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Akses hanya untuk super admin.');

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $salons = Salon::query()
            ->with('owner:id,username,name,email,phone,flaging')
            ->withCount('staff')
            ->when($validated['search'] ?? null, function ($query, string $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%")
                        ->orWhereHas('owner', function ($ownerQuery) use ($search) {
                            $ownerQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhere('username', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('name')
            ->simplePaginate($validated['per_page'] ?? 15);

        $items = collect($salons->items())->map(fn (Salon $salon) => $this->formatSalon($salon))->values();

        return response()->json([
            'success' => true,
            'message' => 'Data salon berhasil diambil.',
            'data' => [
                'salons' => $items,
                'pagination' => [
                    'current_page' => $salons->currentPage(),
                    'per_page' => $salons->perPage(),
                    'has_more_pages' => $salons->hasMorePages(),
                    'next_page' => $salons->hasMorePages() ? $salons->currentPage() + 1 : null,
                ],
            ],
        ]);
    }

    public function toggleStatus(Request $request, Salon $salon, UdevBillingClient $udevClient): JsonResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Akses hanya untuk super admin.');

        $updatedSalon = DB::transaction(function () use ($request, $salon) {
            $lockedSalon = Salon::query()->lockForUpdate()->findOrFail($salon->id);
            $willActivate = ! $lockedSalon->is_active;
            $lockedSalon->is_active = $willActivate;

            if ($willActivate) {
                $now = now();
                $previousEndsAt = $lockedSalon->subscription_ends_at;
                $baseDate = $previousEndsAt?->isFuture() ? $previousEndsAt->copy() : $now->copy();
                $newEndsAt = $baseDate->addDays(3);

                if ($lockedSalon->subscription_started_at === null || ! $previousEndsAt?->isFuture()) {
                    $lockedSalon->subscription_started_at = $now;
                }

                $lockedSalon->subscription_ends_at = $newEndsAt;
                $lockedSalon->save();

                if ($lockedSalon->owner) {
                    $lockedSalon->owner->update([
                        'subscription_started_at' => $lockedSalon->subscription_started_at,
                        'subscription_ends_at' => $lockedSalon->subscription_ends_at,
                    ]);
                }

                SubscriptionPayment::create([
                    'user_id' => $lockedSalon->owner_id,
                    'salon_id' => $lockedSalon->id,
                    'duration_days' => 3,
                    'amount' => null,
                    'paid_at' => $now,
                    'confirmed_at' => $now,
                    'confirmed_by' => $request->user()->id,
                    'notes' => 'Aktivasi salon (+3 hari)',
                    'previous_ends_at' => $previousEndsAt,
                    'new_ends_at' => $newEndsAt,
                ]);
            } else {
                $lockedSalon->save();
                // Jika salon dinonaktifkan, cabut token staf kasir yang terikat ke salon ini
                $lockedSalon->staff()->each(fn ($staff) => $staff->tokens()->delete());
            }

            return $lockedSalon->fresh()->load('owner:id,username,name,email,phone,flaging')->loadCount('staff');
        });

        $udevSync = null;
        if ($updatedSalon->is_active) {
            $udevSync = $udevClient->syncSalon($updatedSalon, 'active');
            $updatedSalon = $updatedSalon->fresh()->load('owner:id,username,name,email,phone,flaging')->loadCount('staff');
        } elseif ($updatedSalon->udev_synced_at !== null) {
            $udevSync = $udevClient->syncSalon($updatedSalon, 'inactive');
            $updatedSalon = $updatedSalon->fresh()->load('owner:id,username,name,email,phone,flaging')->loadCount('staff');
        }

        if ($updatedSalon->is_active) {
            $message = ($udevSync['synced'] ?? false)
                ? "Salon {$updatedSalon->name} aktif (+3 hari) & tersinkron ke UDEV ({$udevSync['external_customer_id']})."
                : "Salon {$updatedSalon->name} aktif (+3 hari), namun sinkron UDEV gagal: ".($udevSync['error'] ?? 'Unknown error');
        } else {
            $message = "Salon {$updatedSalon->name} berhasil dinonaktifkan.";
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'salon' => $this->formatSalon($updatedSalon),
                'udev_sync' => $udevSync,
            ],
        ]);
    }

    private function formatSalon(Salon $salon): array
    {
        return [
            'id' => $salon->id,
            'owner_id' => $salon->owner_id,
            'salon_name' => $salon->name,
            'name' => $salon->owner?->name,
            'username' => $salon->owner?->username,
            'email' => $salon->owner?->email,
            'phone' => $salon->phone ?? $salon->owner?->phone,
            'address' => $salon->address,
            'receipt_footer_title' => $salon->receipt_footer_title,
            'receipt_footer_message' => $salon->receipt_footer_message,
            'is_active' => $salon->is_active,
            'flaging' => $salon->is_active,
            'udev_external_id' => $salon->udev_external_id,
            'udev_customer_id' => $salon->udev_customer_id,
            'udev_synced_at' => $salon->udev_synced_at?->toIso8601String(),
            'udev_sync_error' => $salon->udev_sync_error,
            'staff_count' => (int) ($salon->staff_count ?? 0),
            'subscription_started_at' => $salon->subscription_started_at?->toIso8601String(),
            'subscription_ends_at' => $salon->subscription_ends_at?->toIso8601String(),
            'created_at' => $salon->created_at?->toIso8601String(),
        ];
    }
}
