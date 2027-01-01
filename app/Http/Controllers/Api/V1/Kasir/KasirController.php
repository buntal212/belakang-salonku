<?php

namespace App\Http\Controllers\Api\V1\Kasir;

use App\Http\Controllers\Controller;
use App\Models\BebanHeader;
use App\Models\CashierPayment;
use App\Models\CashierPaymentItem;
use App\Models\PelayananSalon;
use App\Models\Salon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KasirController extends Controller
{
    public function report(Request $request): JsonResponse
    {
        abort_if($request->user()->isKasir(), 403, 'Laporan penjualan hanya dapat diakses oleh pemilik salon atau super admin.');

        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'salon_id' => ['nullable', 'integer', 'exists:salons,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $startDate = $validated['start_date'] ?? now()->startOfMonth()->toDateString();
        $endDate = $validated['end_date'] ?? now()->toDateString();
        $salon = $this->resolveActiveSalon($request, $validated['salon_id'] ?? null);

        if (! $salon) {
            return response()->json([
                'success' => true,
                'data' => [
                    'summary' => [
                        'revenue' => 0,
                        'total_beban' => 0,
                        'net_profit' => 0,
                        'transaction_count' => 0,
                        'beban_count' => 0,
                        'services_sold' => 0,
                        'average_transaction' => 0,
                    ],
                    'payment_methods' => [],
                    'beban_methods' => [],
                    'payments' => [],
                    'bebans' => [],
                    'pagination' => [
                        'current_page' => 1,
                        'per_page' => $validated['per_page'] ?? 20,
                        'has_more_pages' => false,
                        'next_page' => null,
                    ],
                    'period' => ['start_date' => $startDate, 'end_date' => $endDate],
                ],
            ]);
        }

        $baseQuery = CashierPayment::query()
            ->where('salon_id', $salon->id)
            ->whereDate('paid_at', '>=', $startDate)
            ->whereDate('paid_at', '<=', $endDate);

        $transactionCount = (clone $baseQuery)->count();
        $revenue = (float) (clone $baseQuery)->sum('total');
        $servicesSold = (int) CashierPaymentItem::query()
            ->whereIn('cashier_payment_id', (clone $baseQuery)->select('id'))
            ->sum('quantity');
        $paymentMethods = (clone $baseQuery)
            ->selectRaw('payment_method, COUNT(*) as transaction_count, SUM(total) as total')
            ->groupBy('payment_method')
            ->get()
            ->map(fn (CashierPayment $payment) => [
                'payment_method' => $payment->payment_method,
                'transaction_count' => (int) $payment->transaction_count,
                'total' => (float) $payment->total,
            ]);

        $payments = (clone $baseQuery)
            ->with([
                'items:id,cashier_payment_id,service_name,price,quantity,subtotal',
                'salon:id,name,phone,address,logo_path,receipt_footer_title,receipt_footer_message,updated_at',
                'createdByUser:id,name',
            ])
            ->withCount('items')
            ->latest('paid_at')
            ->simplePaginate($validated['per_page'] ?? 20);

        $bebanQuery = BebanHeader::query()
            ->where('salon_id', $salon->id)
            ->whereDate('tanggal', '>=', $startDate)
            ->whereDate('tanggal', '<=', $endDate);

        $bebanCount = (clone $bebanQuery)->count();
        $totalBeban = (float) (clone $bebanQuery)->sum('total');
        $bebanMethods = (clone $bebanQuery)
            ->selectRaw('metode_pembayaran as payment_method, COUNT(*) as transaction_count, SUM(total) as total')
            ->groupBy('metode_pembayaran')
            ->get()
            ->map(fn (BebanHeader $item) => [
                'payment_method' => $item->payment_method,
                'transaction_count' => (int) $item->transaction_count,
                'total' => (float) $item->total,
            ]);

        $bebans = (clone $bebanQuery)
            ->with([
                'rincis:id,beban_header_id,nama_beban,qty,nominal,subtotal,catatan',
                'createdByUser:id,name',
            ])
            ->withCount('rincis')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $formattedPayments = collect($payments->items())->map(fn (CashierPayment $payment) => $this->formatPayment($payment))->values();

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => [
                    'revenue' => $revenue,
                    'total_beban' => $totalBeban,
                    'net_profit' => $revenue - $totalBeban,
                    'transaction_count' => $transactionCount,
                    'beban_count' => $bebanCount,
                    'services_sold' => $servicesSold,
                    'average_transaction' => $transactionCount > 0 ? $revenue / $transactionCount : 0,
                ],
                'payment_methods' => $paymentMethods,
                'beban_methods' => $bebanMethods,
                'payments' => $formattedPayments,
                'bebans' => $bebans,
                'pagination' => [
                    'current_page' => $payments->currentPage(),
                    'per_page' => $payments->perPage(),
                    'has_more_pages' => $payments->hasMorePages(),
                    'next_page' => $payments->hasMorePages() ? $payments->currentPage() + 1 : null,
                ],
                'period' => ['start_date' => $startDate, 'end_date' => $endDate],
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'salon_id' => ['nullable', 'integer', 'exists:salons,id'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $salon = $this->resolveActiveSalon($request, $validated['salon_id'] ?? null);

        if (! $salon) {
            return response()->json(['success' => true, 'data' => ['payments' => []]]);
        }

        $payments = CashierPayment::query()
            ->with([
                'items:id,cashier_payment_id,service_name,price,quantity,subtotal',
                'salon:id,name,phone,address,logo_path,receipt_footer_title,receipt_footer_message,updated_at',
                'createdByUser:id,name',
            ])
            ->withCount('items')
            ->where('salon_id', $salon->id)
            ->when($validated['start_date'] ?? null, fn ($q, string $date) => $q->whereDate('paid_at', '>=', $date))
            ->when($validated['end_date'] ?? null, fn ($q, string $date) => $q->whereDate('paid_at', '<=', $date))
            ->when($validated['search'] ?? null, function ($q, string $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoice_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%");
                });
            })
            ->latest('paid_at')
            ->simplePaginate($validated['per_page'] ?? 30);

        $formattedPayments = collect($payments->items())->map(fn (CashierPayment $payment) => $this->formatPayment($payment))->values();

        return response()->json(['success' => true, 'data' => ['payments' => $formattedPayments]]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $isSuperAdmin = $user->isSuperAdmin();

        $validated = $request->validate([
            'salon_id' => $isSuperAdmin
                ? ['nullable', 'integer', 'exists:salons,id']
                : ['nullable', 'integer'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+()\-\s]{8,20}$/'],
            'payment_method' => ['required', Rule::in(['cash', 'qris', 'transfer'])],
            'amount_paid' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $salon = $this->resolveActiveSalon($request, $validated['salon_id'] ?? null);
        abort_unless($salon, 422, 'Pilih salon terlebih dahulu melalui menu Data Salon.');

        $serviceIds = collect($validated['items'])->pluck('service_id')->unique();
        $services = PelayananSalon::query()
            ->where('salon_id', $salon->id)
            ->whereIn('id', $serviceIds)
            ->get()
            ->keyBy('id');

        if ($services->count() !== $serviceIds->count()) {
            throw ValidationException::withMessages(['items' => 'Terdapat pelayanan yang tidak dimiliki salon terpilih.']);
        }

        $lines = collect($validated['items'])->map(function (array $line) use ($services) {
            $service = $services->get($line['service_id']);
            $subtotal = (float) $service->harga * $line['quantity'];

            return [
                'pelayanan_salon_id' => $service->id,
                'service_name' => $service->nama_pelayanan,
                'price' => $service->harga,
                'quantity' => $line['quantity'],
                'subtotal' => $subtotal,
            ];
        });

        $subtotal = (float) $lines->sum('subtotal');
        $discount = (float) ($validated['discount'] ?? 0);

        if ($discount > $subtotal) {
            throw ValidationException::withMessages(['discount' => 'Diskon tidak boleh melebihi subtotal transaksi.']);
        }

        $total = $subtotal - $discount;
        $amountPaid = $validated['payment_method'] === 'cash'
            ? (float) ($validated['amount_paid'] ?? 0)
            : $total;

        if ($amountPaid < $total) {
            throw ValidationException::withMessages(['amount_paid' => 'Nominal pembayaran kurang dari total transaksi.']);
        }

        $payment = DB::transaction(function () use ($request, $validated, $salon, $lines, $subtotal, $discount, $total, $amountPaid) {
            $payment = CashierPayment::create([
                'user_id' => $salon->owner_id,
                'salon_id' => $salon->id,
                'created_by' => $request->user()->id,
                'invoice_number' => 'KSR-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'customer_name' => $validated['customer_name'] ?? null,
                'customer_phone' => $validated['customer_phone'] ?? null,
                'payment_method' => $validated['payment_method'],
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $total,
                'amount_paid' => $amountPaid,
                'change_amount' => $amountPaid - $total,
                'paid_at' => now(),
            ]);
            $payment->items()->createMany($lines->all());

            return $payment->load([
                'items',
                'salon:id,name,phone,address,logo_path,receipt_footer_title,receipt_footer_message,updated_at',
                'createdByUser:id,name',
            ])->loadCount('items');
        });

        return response()->json([
            'success' => true,
            'message' => 'Pembayaran berhasil disimpan.',
            'data' => ['payment' => $this->formatPayment($payment)],
        ], 201);
    }

    private function resolveActiveSalon(Request $request, ?int $explicitSalonId = null): ?Salon
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            $targetId = $explicitSalonId ?: $user->active_salon_id;

            return $targetId ? Salon::find($targetId) : null;
        }

        return $user->currentSalon();
    }

    private function formatPayment(CashierPayment $payment): array
    {
        return array_merge($payment->toArray(), [
            'salon_id' => $payment->salon_id,
            'user_id' => $payment->salon_id ?? $payment->user_id,
            'user' => $payment->salon ? [
                'id' => $payment->salon->id,
                'salon_name' => $payment->salon->name,
                'phone' => $payment->salon->phone,
                'address' => $payment->salon->address,
                'logo_url' => $payment->salon->logoUrl(),
                'receipt_footer_title' => $payment->salon->receipt_footer_title,
                'receipt_footer_message' => $payment->salon->receipt_footer_message,
            ] : null,
            'created_by_user' => $payment->createdByUser ? [
                'id' => $payment->createdByUser->id,
                'name' => $payment->createdByUser->name,
            ] : null,
        ]);
    }
}
