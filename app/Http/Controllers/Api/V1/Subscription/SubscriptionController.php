<?php

namespace App\Http\Controllers\Api\V1\Subscription;

use App\Http\Controllers\Controller;
use App\Models\Salon;
use App\Models\SubscriptionPayment;
use App\Services\Udev\UdevBillingClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriptionController extends Controller
{
    public function store(Request $request, Salon $salon, UdevBillingClient $udevClient): JsonResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Akses hanya untuk super admin.');

        $validated = $request->validate([
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'paid_at' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:255', 'unique:subscription_payments,reference'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $durationDays = (int) ($validated['duration_days'] ?? 30);

        [$payment, $updatedSalon] = DB::transaction(function () use ($request, $salon, $validated, $durationDays) {
            $lockedSalon = Salon::query()->lockForUpdate()->findOrFail($salon->id);
            $now = now();
            $previousEndsAt = $lockedSalon->subscription_ends_at;
            $baseDate = $previousEndsAt?->isFuture() ? $previousEndsAt->copy() : $now->copy();
            $newEndsAt = $baseDate->addDays($durationDays);

            if ($lockedSalon->subscription_started_at === null || ! $previousEndsAt?->isFuture()) {
                $lockedSalon->subscription_started_at = $now;
            }

            $lockedSalon->subscription_ends_at = $newEndsAt;
            $lockedSalon->is_active = true;
            $lockedSalon->save();

            // Sinkronkan juga ke record owner agar kompatibel dengan field legacy
            if ($lockedSalon->owner) {
                $lockedSalon->owner->update([
                    'subscription_started_at' => $lockedSalon->subscription_started_at,
                    'subscription_ends_at' => $lockedSalon->subscription_ends_at,
                ]);
            }

            $payment = SubscriptionPayment::create([
                'user_id' => $lockedSalon->owner_id,
                'salon_id' => $lockedSalon->id,
                'duration_days' => $durationDays,
                'amount' => $validated['amount'] ?? null,
                'paid_at' => $validated['paid_at'] ?? $now,
                'confirmed_at' => $now,
                'confirmed_by' => $request->user()->id,
                'reference' => $validated['reference'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'previous_ends_at' => $previousEndsAt,
                'new_ends_at' => $newEndsAt,
            ]);

            return [$payment, $lockedSalon->fresh()->load('owner:id,username,name,email,phone,flaging')->loadCount('staff')];
        });

        $udevSync = $udevClient->syncSalon($updatedSalon, 'active');
        $updatedSalon = $updatedSalon->fresh()->load('owner:id,username,name,email,phone,flaging')->loadCount('staff');

        $message = ($udevSync['synced'] ?? false)
            ? "Masa aktif salon ditambah {$durationDays} hari & tersinkron ke UDEV ({$udevSync['external_customer_id']})."
            : "Masa aktif salon ditambah {$durationDays} hari, namun sinkron UDEV gagal: ".($udevSync['error'] ?? 'Unknown error');

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'salon' => [
                    'id' => $updatedSalon->id,
                    'owner_id' => $updatedSalon->owner_id,
                    'salon_name' => $updatedSalon->name,
                    'name' => $updatedSalon->owner?->name,
                    'username' => $updatedSalon->owner?->username,
                    'email' => $updatedSalon->owner?->email,
                    'phone' => $updatedSalon->phone ?? $updatedSalon->owner?->phone,
                    'address' => $updatedSalon->address,
                    'is_active' => $updatedSalon->is_active,
                    'flaging' => $updatedSalon->is_active,
                    'udev_external_id' => $updatedSalon->udev_external_id,
                    'udev_customer_id' => $updatedSalon->udev_customer_id,
                    'udev_synced_at' => $updatedSalon->udev_synced_at?->toIso8601String(),
                    'udev_sync_error' => $updatedSalon->udev_sync_error,
                    'staff_count' => (int) ($updatedSalon->staff_count ?? 0),
                    'subscription_started_at' => $updatedSalon->subscription_started_at?->toIso8601String(),
                    'subscription_ends_at' => $updatedSalon->subscription_ends_at?->toIso8601String(),
                ],
                'payment' => $payment,
                'udev_sync' => $udevSync,
            ],
        ]);
    }
}
