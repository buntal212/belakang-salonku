<?php

namespace App\Services\Udev;

use App\Models\Salon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class UdevBillingClient
{
    private string $baseUrl;

    private string $appCode;

    private string $token;

    private int $timeout;

    private int $connectTimeout;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.udev.base_url', 'https://apiudev.udumbara.my.id'), '/');
        $this->appCode = (string) config('services.udev.app_code', 'APP0004');
        $this->token = (string) config('services.udev.token', '');
        $this->timeout = (int) config('services.udev.timeout', 10);
        $this->connectTimeout = (int) config('services.udev.connect_timeout', 3);
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl("{$this->baseUrl}/api/v1/integrations")
            ->withToken($this->token)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->connectTimeout($this->connectTimeout);
    }

    /**
     * Upsert data salon sebagai pelanggan ke UDEV Centralized Billing.
     *
     * @return array{synced: bool, external_customer_id: string, udev_customer_id: ?int, error: ?string}
     */
    public function syncSalon(Salon $salon, string $status = 'active'): array
    {
        $salon->loadMissing('owner:id,name,email,phone');
        $externalId = $salon->udev_external_id ?: "SALON-{$salon->id}";

        if ($this->token === '') {
            $error = "UDEV_INTEGRATION_TOKEN untuk {$this->appCode} belum dikonfigurasi di .env.";
            $salon->forceFill([
                'udev_external_id' => $externalId,
                'udev_sync_error' => Str::limit($error, 250),
            ])->save();

            Log::warning('UDEV sync skipped: token missing', [
                'app_code' => $this->appCode,
                'salon_id' => $salon->id,
                'external_customer_id' => $externalId,
            ]);

            return [
                'synced' => false,
                'external_customer_id' => $externalId,
                'udev_customer_id' => $salon->udev_customer_id,
                'error' => $error,
            ];
        }

        $payload = [
            'external_customer_id' => $externalId,
            'name' => trim((string) $salon->name),
            'owner_name' => $salon->owner?->name ? trim((string) $salon->owner->name) : null,
            'email' => $salon->owner?->email ? trim((string) $salon->owner->email) : null,
            'phone' => trim((string) ($salon->phone ?: $salon->owner?->phone ?: '')) ?: null,
            'status' => $status === 'inactive' ? 'inactive' : 'active',
        ];

        try {
            $response = $this->http()->post('/customers', $payload);

            if ($response->successful()) {
                $data = $response->json('data') ?? [];
                $udevCustomerId = isset($data['id']) ? (int) $data['id'] : $salon->udev_customer_id;

                $salon->forceFill([
                    'udev_external_id' => $externalId,
                    'udev_customer_id' => $udevCustomerId,
                    'udev_synced_at' => now(),
                    'udev_sync_error' => null,
                ])->save();

                return [
                    'synced' => true,
                    'external_customer_id' => $externalId,
                    'udev_customer_id' => $udevCustomerId,
                    'error' => null,
                ];
            }

            $errorMessage = (string) ($response->json('message') ?: "HTTP {$response->status()} dari UDEV.");
            $salon->forceFill([
                'udev_external_id' => $externalId,
                'udev_sync_error' => Str::limit($errorMessage, 250),
            ])->save();

            Log::error('UDEV customer sync failed', [
                'app_code' => $this->appCode,
                'salon_id' => $salon->id,
                'external_customer_id' => $externalId,
                'http_status' => $response->status(),
                'response' => $response->json() ?? $response->body(),
            ]);

            return [
                'synced' => false,
                'external_customer_id' => $externalId,
                'udev_customer_id' => $salon->udev_customer_id,
                'error' => $errorMessage,
            ];
        } catch (ConnectionException $exception) {
            $errorMessage = 'Koneksi ke server UDEV gagal/timeout.';
            $salon->forceFill([
                'udev_external_id' => $externalId,
                'udev_sync_error' => $errorMessage,
            ])->save();

            Log::error('UDEV customer sync connection error', [
                'app_code' => $this->appCode,
                'salon_id' => $salon->id,
                'message' => $exception->getMessage(),
            ]);

            return [
                'synced' => false,
                'external_customer_id' => $externalId,
                'udev_customer_id' => $salon->udev_customer_id,
                'error' => $errorMessage,
            ];
        } catch (Throwable $exception) {
            $errorMessage = $exception->getMessage() ?: 'Gagal sinkronisasi ke UDEV.';
            $salon->forceFill([
                'udev_external_id' => $externalId,
                'udev_sync_error' => Str::limit($errorMessage, 250),
            ])->save();

            Log::error('UDEV customer sync unexpected error', [
                'app_code' => $this->appCode,
                'salon_id' => $salon->id,
                'message' => $exception->getMessage(),
            ]);

            return [
                'synced' => false,
                'external_customer_id' => $externalId,
                'udev_customer_id' => $salon->udev_customer_id,
                'error' => $errorMessage,
            ];
        }
    }

    /**
     * Ambil katalog paket langganan aktif aplikasi dari UDEV.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listSubscriptionPlans(): array
    {
        $this->ensureTokenConfigured();

        try {
            $response = $this->http()->get('/subscription-plans', ['per_page' => 100]);

            if ($response->successful()) {
                return $response->json('data') ?? [];
            }

            $this->logApiError('listSubscriptionPlans', $response);
            throw new RuntimeException($this->extractApiError($response, 'Gagal memuat paket langganan dari UDEV.'));
        } catch (ConnectionException $e) {
            Log::error('UDEV listSubscriptionPlans connection error: '.$e->getMessage());
            throw new RuntimeException('Layanan pembayaran UDEV sedang tidak dapat dijangkau.');
        }
    }

    /**
     * Simulasi harga dan durasi invoice.
     *
     * @return array<string, mixed>
     */
    public function previewInvoice(string $externalCustomerId, string $planCode, int $periodCount = 1): array
    {
        $this->ensureTokenConfigured();

        try {
            $response = $this->http()->post("/customers/{$externalCustomerId}/invoice-preview", [
                'subscription_plan_code' => $planCode,
                'period_count' => max(1, min(12, $periodCount)),
            ]);

            if ($response->successful()) {
                return $response->json('data') ?? [];
            }

            $this->logApiError('previewInvoice', $response, ['external_id' => $externalCustomerId, 'plan' => $planCode]);
            throw new RuntimeException($this->extractApiError($response, 'Gagal menghitung simulasi harga paket.'));
        } catch (ConnectionException $e) {
            Log::error('UDEV previewInvoice connection error: '.$e->getMessage());
            throw new RuntimeException('Layanan pembayaran UDEV tidak merespons.');
        }
    }

    /**
     * Terbitkan invoice penagihan baru.
     *
     * @return array<string, mixed>
     */
    public function createInvoice(
        string $externalCustomerId,
        string $planCode,
        string $dueAtIso8601,
        int $periodCount = 1,
        ?string $idempotencyKey = null,
    ): array {
        $this->ensureTokenConfigured();
        $idempotencyKey = $idempotencyKey ?: ('inv-'.$externalCustomerId.'-'.time().'-'.Str::random(6));

        try {
            $response = $this->http()
                ->withHeader('Idempotency-Key', $idempotencyKey)
                ->post("/customers/{$externalCustomerId}/invoices", [
                    'subscription_plan_code' => $planCode,
                    'due_at' => $dueAtIso8601,
                    'period_count' => max(1, min(12, $periodCount)),
                    'idempotency_key' => $idempotencyKey,
                ]);

            if ($response->successful()) {
                return $response->json('data') ?? [];
            }

            $this->logApiError('createInvoice', $response, ['external_id' => $externalCustomerId]);
            throw new RuntimeException($this->extractApiError($response, 'Gagal menerbitkan invoice di UDEV.'));
        } catch (ConnectionException $e) {
            Log::error('UDEV createInvoice connection error: '.$e->getMessage());
            throw new RuntimeException('Gagal menghubungi server UDEV untuk membuat tagihan.');
        }
    }

    /**
     * Inisiasi checkout pembayaran melalui payment gateway UDEV (DANA / Midtrans).
     *
     * @return array<string, mixed>
     */
    public function checkoutInvoice(
        string $invoiceNumber,
        string $paymentMethod = 'qris',
        ?string $provider = null,
        ?string $bank = null,
        ?string $idempotencyKey = null,
    ): array {
        $this->ensureTokenConfigured();
        $idempotencyKey = $idempotencyKey ?: ('chk-'.$invoiceNumber.'-'.Str::random(6));
        $resolvedProvider = $provider ?: (string) config('services.udev.provider', 'dana');

        $payload = [
            'provider' => $resolvedProvider,
            'payment_method' => $paymentMethod,
            'idempotency_key' => $idempotencyKey,
        ];

        if (! empty($bank)) {
            $payload['bank'] = $bank;
        }

        try {
            $response = $this->http()
                ->withHeader('Idempotency-Key', $idempotencyKey)
                ->post("/invoices/{$invoiceNumber}/checkout", $payload);

            if ($response->successful()) {
                return $response->json('data') ?? [];
            }

            $this->logApiError('checkoutInvoice', $response, [
                'invoice' => $invoiceNumber,
                'provider' => $resolvedProvider,
                'method' => $paymentMethod,
            ]);
            throw new RuntimeException($this->extractApiError($response, 'Gagal memulai pembayaran melalui payment gateway.'));
        } catch (ConnectionException) {
            return $this->getInvoiceDetail($invoiceNumber);
        }
    }

    /**
     * Cek status terkini invoice beserta detail pembayaran & langganan.
     *
     * @return array<string, mixed>
     */
    public function getInvoiceDetail(string $invoiceNumber, bool $reconcile = false): array
    {
        $this->ensureTokenConfigured();

        try {
            $response = $this->http()->get("/invoices/{$invoiceNumber}", [
                'reconcile' => $reconcile ? 'true' : 'false',
            ]);

            if ($response->successful()) {
                return $response->json('data') ?? [];
            }

            $this->logApiError('getInvoiceDetail', $response, ['invoice' => $invoiceNumber]);
            throw new RuntimeException($this->extractApiError($response, 'Invoice tidak ditemukan di UDEV.'));
        } catch (ConnectionException $e) {
            Log::error('UDEV getInvoiceDetail connection error: '.$e->getMessage());
            throw new RuntimeException('Tidak dapat memeriksa status pembayaran saat ini.');
        }
    }

    /**
     * Ambil riwayat transaksi/invoice pelanggan dari UDEV.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCustomerTransactions(string $externalCustomerId): array
    {
        if ($this->token === '') {
            return [];
        }

        try {
            $response = $this->http()->get("/customers/{$externalCustomerId}/transactions", ['per_page' => 15]);

            if ($response->successful()) {
                return $response->json('data') ?? [];
            }

            return [];
        } catch (Throwable) {
            return [];
        }
    }

    private function ensureTokenConfigured(): void
    {
        if ($this->token === '') {
            throw new RuntimeException("UDEV_INTEGRATION_TOKEN untuk {$this->appCode} belum dikonfigurasi pada server.");
        }
    }

    private function extractApiError(Response $response, string $fallback): string
    {
        $errors = $response->json('errors');
        if (is_array($errors)) {
            foreach ($errors as $messages) {
                if (is_array($messages) && ! empty($messages[0]) && is_string($messages[0])) {
                    return $messages[0];
                }
                if (is_string($messages) && $messages !== '') {
                    return $messages;
                }
            }
        }

        $message = $response->json('message');

        return is_string($message) && $message !== '' ? $message : $fallback;
    }

    private function logApiError(string $action, Response $response, array $context = []): void
    {
        Log::warning("UDEV API error: {$action}", array_merge($context, [
            'app_code' => $this->appCode,
            'http_status' => $response->status(),
            'body' => $response->json() ?? $response->body(),
        ]));
    }
}
