<?php

namespace App\Http\Controllers\Api\V1\Kasir;

use App\Http\Controllers\Controller;
use App\Models\CashierPayment;
use App\Models\PelayananSalon;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KasirController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'salon_id' => ['nullable', 'integer', 'exists:users,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $payments = CashierPayment::query()
            ->withCount('items')
            ->when($request->user()->username !== 'sa', fn (Builder $query) => $query->where('user_id', $request->user()->id))
            ->when($request->user()->username === 'sa', fn (Builder $query) => $query
                ->with('user:id,salon_name')
                ->when($validated['salon_id'] ?? null, fn (Builder $query, int $salonId) => $query->where('user_id', $salonId)))
            ->latest('paid_at')
            ->simplePaginate($validated['per_page'] ?? 30);

        return response()->json(['success' => true, 'data' => ['payments' => $payments->items()]]);
    }

    public function store(Request $request): JsonResponse
    {
        $isSuperAdmin = $request->user()->username === 'sa';
        $validated = $request->validate([
            'salon_id' => $isSuperAdmin
                ? ['required', 'integer', Rule::exists('users', 'id')->where(fn ($query) => $query->where('username', '!=', 'sa'))]
                : ['prohibited'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', Rule::in(['cash', 'qris', 'transfer'])],
            'amount_paid' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $owner = $isSuperAdmin ? User::findOrFail($validated['salon_id']) : $request->user();
        $serviceIds = collect($validated['items'])->pluck('service_id')->unique();
        $services = PelayananSalon::query()
            ->where('user_id', $owner->id)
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

        $total = $lines->sum('subtotal');
        $amountPaid = $validated['payment_method'] === 'cash'
            ? (float) ($validated['amount_paid'] ?? 0)
            : $total;

        if ($amountPaid < $total) {
            throw ValidationException::withMessages(['amount_paid' => 'Nominal pembayaran kurang dari total transaksi.']);
        }

        $payment = DB::transaction(function () use ($request, $validated, $owner, $lines, $total, $amountPaid) {
            $payment = CashierPayment::create([
                'user_id' => $owner->id,
                'created_by' => $request->user()->id,
                'invoice_number' => 'KSR-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'customer_name' => $validated['customer_name'] ?? null,
                'payment_method' => $validated['payment_method'],
                'subtotal' => $total,
                'total' => $total,
                'amount_paid' => $amountPaid,
                'change_amount' => $amountPaid - $total,
                'paid_at' => now(),
            ]);
            $payment->items()->createMany($lines->all());

            return $payment->load(['items', 'user:id,salon_name'])->loadCount('items');
        });

        return response()->json([
            'success' => true,
            'message' => 'Pembayaran berhasil disimpan.',
            'data' => ['payment' => $payment],
        ], 201);
    }
}
