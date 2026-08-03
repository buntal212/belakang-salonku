<?php

namespace App\Http\Controllers\Api\V1\Subscription;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriptionController extends Controller
{
    public function store(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->username === 'sa', 403, 'Akses hanya untuk super admin.');
        abort_if($user->username === 'sa' || $user->salon_name === null, 422, 'User bukan akun salon.');

        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:0'],
            'paid_at' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:255', 'unique:subscription_payments,reference'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        [$payment, $salon] = DB::transaction(function () use ($request, $user, $validated) {
            $salon = User::query()->lockForUpdate()->findOrFail($user->id);
            $now = now();
            $previousEndsAt = $salon->subscription_ends_at;
            $baseDate = $previousEndsAt?->isFuture() ? $previousEndsAt->copy() : $now->copy();
            $newEndsAt = $baseDate->addDays(30);

            if ($salon->subscription_started_at === null || ! $previousEndsAt?->isFuture()) {
                $salon->subscription_started_at = $now;
            }

            $salon->subscription_ends_at = $newEndsAt;
            $salon->save();

            $payment = SubscriptionPayment::create([
                'user_id' => $salon->id,
                'duration_days' => 30,
                'amount' => $validated['amount'] ?? null,
                'paid_at' => $validated['paid_at'] ?? $now,
                'confirmed_at' => $now,
                'confirmed_by' => $request->user()->id,
                'reference' => $validated['reference'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'previous_ends_at' => $previousEndsAt,
                'new_ends_at' => $newEndsAt,
            ]);

            return [$payment, $salon->fresh()];
        });

        return response()->json([
            'success' => true,
            'message' => 'Masa aktif salon berhasil ditambah 30 hari.',
            'data' => ['salon' => $salon, 'payment' => $payment],
        ]);
    }
}
