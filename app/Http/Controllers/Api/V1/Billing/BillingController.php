<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Http\Controllers\Controller;
use App\Models\Salon;
use App\Models\SubscriptionPayment;
use App\Services\Udev\UdevBillingClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class BillingController extends Controller
{
    public function __construct(
        private readonly UdevBillingClient $udev,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $salon = $this->resolveSalon($request);
        $externalId = $salon->udev_external_id ?: "SALON-{$salon->id}";

        $plans = [];
        $transactions = [];
        $udevError = null;

        try {
            $plans = $this->udev->listSubscriptionPlans();
            $transactions = $this->udev->getCustomerTransactions($externalId);

            foreach ($transactions as $trx) {
                if (($trx['status'] ?? '') === 'paid') {
                    $this->syncPaidSubscriptionLocally($request, $salon, $trx);
                }
            }
            $salon->refresh();
        } catch (Throwable $exception) {
            $udevError = $exception->getMessage();
        }

        return response()->json([
            'success' => true,
            'data' => [
                'salon' => [
                    'id' => $salon->id,
                    'name' => $salon->name,
                    'is_active' => $salon->is_active,
                    'has_active_subscription' => $salon->hasActiveSubscription(),
                    'subscription_started_at' => $salon->subscription_started_at?->toIso8601String(),
                    'subscription_ends_at' => $salon->subscription_ends_at?->toIso8601String(),
                    'udev_external_id' => $externalId,
                    'udev_synced_at' => $salon->udev_synced_at?->toIso8601String(),
                ],
                'plans' => $plans,
                'transactions' => $transactions,
                'udev_error' => $udevError,
            ],
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $salon = $this->resolveSalon($request);
        $validated = $request->validate([
            'subscription_plan_code' => ['required', 'string', 'max:100'],
            'period_count' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        try {
            $sync = $this->udev->syncSalon($salon, $salon->is_active ? 'active' : 'inactive');
            if (! $sync['synced']) {
                return response()->json([
                    'success' => false,
                    'message' => $sync['error'] ?: 'Gagal sinkronisasi data salon ke UDEV.',
                ], 422);
            }

            $preview = $this->udev->previewInvoice(
                $sync['external_customer_id'],
                $validated['subscription_plan_code'],
                (int) ($validated['period_count'] ?? 1),
            );

            return response()->json([
                'success' => true,
                'data' => $preview,
            ]);
        } catch (Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function checkout(Request $request): JsonResponse
    {
        $salon = $this->resolveSalon($request);
        $validated = $request->validate([
            'subscription_plan_code' => ['required', 'string', 'max:100'],
            'period_count' => ['nullable', 'integer', 'min:1', 'max:12'],
            'provider' => ['nullable', 'string', Rule::in(['dana', 'midtrans'])],
            'payment_method' => ['required', 'string', Rule::in([
                'qris',
                'dana_wallet',
                'va_bri',
                'va_cimb',
                'va_btpn',
                'va_pani',
                'va_bca',
                'va_bni',
                'va_permata',
                'va_mandiri',
                'gopay',
            ])],
        ]);

        $periodCount = (int) ($validated['period_count'] ?? 1);
        $paymentMethod = $validated['payment_method'];
        $provider = $validated['provider'] ?? (string) config('services.udev.provider', 'dana');
        $bank = str_starts_with($paymentMethod, 'va_') ? substr($paymentMethod, 3) : null;
        $idempotencyBase = 'sln-'.$salon->id.'-'.time().'-'.Str::lower(Str::random(5));

        try {
            $sync = $this->udev->syncSalon($salon, 'active');
            if (! $sync['synced']) {
                return response()->json([
                    'success' => false,
                    'message' => $sync['error'] ?: 'Gagal menyinkronkan profil salon ke UDEV.',
                ], 422);
            }

            $dueAt = CarbonImmutable::now()->addHours(24)->toISOString();
            $invoice = $this->udev->createInvoice(
                $sync['external_customer_id'],
                $validated['subscription_plan_code'],
                $dueAt,
                $periodCount,
                $idempotencyBase.'-inv',
            );

            $invoiceNumber = (string) ($invoice['invoice_number'] ?? '');
            if ($invoiceNumber === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Nomor invoice tidak diterima dari UDEV.',
                ], 422);
            }

            $checkoutData = $this->udev->checkoutInvoice(
                $invoiceNumber,
                $paymentMethod,
                $provider,
                $bank,
                $idempotencyBase.'-chk',
            );

            return response()->json([
                'success' => true,
                'message' => 'Invoice pembayaran berhasil dibuat.',
                'data' => $checkoutData,
            ], 201);
        } catch (Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function invoiceStatus(Request $request, string $invoiceNumber): JsonResponse
    {
        $salon = $this->resolveSalon($request);

        try {
            $invoiceData = $this->udev->getInvoiceDetail($invoiceNumber, reconcile: true);

            if (($invoiceData['status'] ?? '') === 'paid') {
                $this->syncPaidSubscriptionLocally($request, $salon, $invoiceData);
                $salon->refresh();
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'invoice' => $invoiceData,
                    'salon_subscription_ends_at' => $salon->subscription_ends_at?->toIso8601String(),
                    'user' => $request->user()->fresh()->toFrontendArray(),
                ],
            ]);
        } catch (Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    private function syncPaidSubscriptionLocally(Request $request, Salon $salon, array $invoiceData): void
    {
        $invoiceNumber = (string) ($invoiceData['invoice_number'] ?? '');
        $periodCount = max(1, (int) ($invoiceData['period_count'] ?? $invoiceData['plan']['period_count'] ?? 1));
        $durationDays = max(1, (int) ($invoiceData['plan']['duration_days'] ?? ($periodCount * 30)));
        $amount = isset($invoiceData['pricing']['final_price'])
            ? (float) $invoiceData['pricing']['final_price']
            : (isset($invoiceData['amount']) ? (float) $invoiceData['amount'] : null);

        DB::transaction(function () use ($request, $salon, $invoiceNumber, $durationDays, $amount) {
            $lockedSalon = Salon::query()->lockForUpdate()->findOrFail($salon->id);

            if ($invoiceNumber !== '' && SubscriptionPayment::query()->where('reference', $invoiceNumber)->exists()) {
                return;
            }

            $now = now();
            $previousEndsAt = $lockedSalon->subscription_ends_at;
            $hasRemainingTime = $previousEndsAt?->isFuture() ?? false;

            // Jika masih ada sisa masa aktif, tambahkan durasi baru di atas tanggal berakhir saat ini
            $baseDate = $hasRemainingTime ? $previousEndsAt->copy() : $now->copy();
            $newEndsAt = $baseDate->addDays($durationDays);
            $newStartsAt = ($lockedSalon->subscription_started_at === null || ! $hasRemainingTime)
                ? $now
                : $lockedSalon->subscription_started_at;

            $lockedSalon->subscription_started_at = $newStartsAt;
            $lockedSalon->subscription_ends_at = $newEndsAt;
            $lockedSalon->is_active = true;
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
                'duration_days' => $durationDays,
                'amount' => $amount,
                'paid_at' => $now,
                'confirmed_at' => $now,
                'confirmed_by' => $request->user()->id,
                'reference' => $invoiceNumber !== '' ? $invoiceNumber : null,
                'notes' => "Pembayaran langganan via UDEV (+{$durationDays} hari)",
                'previous_ends_at' => $previousEndsAt,
                'new_ends_at' => $newEndsAt,
            ]);
        });
    }

    private function resolveSalon(Request $request): Salon
    {
        $user = $request->user();
        abort_if($user->isKasir(), 403, 'Menu langganan hanya untuk pemilik salon atau super admin.');

        $salon = $user->currentSalon();
        abort_unless($salon, 422, 'Pilih salon terlebih dahulu melalui menu Data Salon.');

        return $salon;
    }
}
