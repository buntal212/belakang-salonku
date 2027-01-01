<?php

namespace App\Http\Controllers\Api\V1\Beban;

use App\Http\Controllers\Controller;
use App\Models\BebanHeader;
use App\Models\Salon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BebanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_if($request->user()->isKasir(), 403, 'Pencatatan beban hanya untuk pemilik salon atau super admin.');

        $validated = $request->validate([
            'salon_id' => ['nullable', 'integer', 'exists:salons,id'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $salon = $this->resolveActiveSalon($request, $validated['salon_id'] ?? null);

        if (! $salon) {
            return response()->json([
                'success' => true,
                'data' => [
                    'bebans' => [],
                    'summary' => [
                        'total_nominal' => 0,
                        'total_transaksi' => 0,
                    ],
                ],
            ]);
        }

        $baseQuery = BebanHeader::query()
            ->where('salon_id', $salon->id)
            ->when($validated['start_date'] ?? null, fn ($q, string $date) => $q->whereDate('tanggal', '>=', $date))
            ->when($validated['end_date'] ?? null, fn ($q, string $date) => $q->whereDate('tanggal', '<=', $date))
            ->when($validated['search'] ?? null, function ($q, string $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('nomor_beban', 'like', "%{$search}%")
                        ->orWhere('keterangan', 'like', "%{$search}%")
                        ->orWhereHas('rincis', fn ($r) => $r->where('nama_beban', 'like', "%{$search}%"));
                });
            });

        $totalTransaksi = (clone $baseQuery)->count();
        $totalNominal = (float) (clone $baseQuery)->sum('total');

        $bebans = (clone $baseQuery)
            ->with([
                'rincis:id,beban_header_id,nama_beban,qty,nominal,subtotal,catatan',
                'createdByUser:id,name',
            ])
            ->withCount('rincis')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->simplePaginate($validated['per_page'] ?? 30);

        return response()->json([
            'success' => true,
            'data' => [
                'bebans' => $bebans->items(),
                'summary' => [
                    'total_nominal' => $totalNominal,
                    'total_transaksi' => $totalTransaksi,
                ],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_if($request->user()->isKasir(), 403, 'Pencatatan beban hanya untuk pemilik salon atau super admin.');

        $validated = $this->validatePayload($request);
        $salon = $this->resolveActiveSalon($request, $validated['salon_id'] ?? null);
        abort_unless($salon, 422, 'Pilih salon terlebih dahulu melalui menu Data Salon.');

        $lines = $this->prepareLines($validated['rincis']);
        $total = (float) $lines->sum('subtotal');

        $beban = DB::transaction(function () use ($request, $validated, $salon, $lines, $total) {
            $header = BebanHeader::create([
                'salon_id' => $salon->id,
                'user_id' => $salon->owner_id,
                'created_by' => $request->user()->id,
                'nomor_beban' => 'BBN-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'tanggal' => $validated['tanggal'],
                'keterangan' => $validated['keterangan'] ?? null,
                'metode_pembayaran' => $validated['metode_pembayaran'],
                'total' => $total,
            ]);

            $header->rincis()->createMany($lines->all());

            return $header->load([
                'rincis:id,beban_header_id,nama_beban,qty,nominal,subtotal,catatan',
                'createdByUser:id,name',
            ])->loadCount('rincis');
        });

        return response()->json([
            'success' => true,
            'message' => 'Catatan beban berhasil disimpan.',
            'data' => ['beban' => $beban],
        ], 201);
    }

    public function update(Request $request, BebanHeader $beban): JsonResponse
    {
        abort_if($request->user()->isKasir(), 403, 'Pencatatan beban hanya untuk pemilik salon atau super admin.');

        $validated = $this->validatePayload($request);
        $salon = $this->resolveActiveSalon($request, $validated['salon_id'] ?? null);
        abort_unless($salon && (int) $beban->salon_id === (int) $salon->id, 404, 'Data beban tidak ditemukan.');

        $lines = $this->prepareLines($validated['rincis']);
        $total = (float) $lines->sum('subtotal');

        $updated = DB::transaction(function () use ($beban, $validated, $lines, $total) {
            $beban->update([
                'tanggal' => $validated['tanggal'],
                'keterangan' => $validated['keterangan'] ?? null,
                'metode_pembayaran' => $validated['metode_pembayaran'],
                'total' => $total,
            ]);

            $beban->rincis()->delete();
            $beban->rincis()->createMany($lines->all());

            return $beban->fresh()->load([
                'rincis:id,beban_header_id,nama_beban,qty,nominal,subtotal,catatan',
                'createdByUser:id,name',
            ])->loadCount('rincis');
        });

        return response()->json([
            'success' => true,
            'message' => 'Catatan beban berhasil diperbarui.',
            'data' => ['beban' => $updated],
        ]);
    }

    public function destroy(Request $request, BebanHeader $beban): JsonResponse
    {
        abort_if($request->user()->isKasir(), 403, 'Pencatatan beban hanya untuk pemilik salon atau super admin.');

        $salon = $this->resolveActiveSalon($request);
        abort_unless($salon && (int) $beban->salon_id === (int) $salon->id, 404, 'Data beban tidak ditemukan.');

        $beban->delete();

        return response()->json([
            'success' => true,
            'message' => 'Catatan beban berhasil dihapus.',
        ]);
    }

    private function validatePayload(Request $request): array
    {
        $isSuperAdmin = $request->user()->isSuperAdmin();

        return $request->validate([
            'salon_id' => $isSuperAdmin
                ? ['nullable', 'integer', 'exists:salons,id']
                : ['nullable', 'integer'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'metode_pembayaran' => ['required', Rule::in(['cash', 'qris', 'transfer'])],
            'rincis' => ['required', 'array', 'min:1'],
            'rincis.*.nama_beban' => ['required', 'string', 'max:150'],
            'rincis.*.qty' => ['required', 'integer', 'min:1', 'max:10000'],
            'rincis.*.nominal' => ['required', 'numeric', 'min:0'],
            'rincis.*.catatan' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function prepareLines(array $rincis)
    {
        return collect($rincis)->map(function (array $line) {
            $qty = (int) $line['qty'];
            $nominal = (float) $line['nominal'];

            return [
                'nama_beban' => trim($line['nama_beban']),
                'qty' => $qty,
                'nominal' => $nominal,
                'subtotal' => $qty * $nominal,
                'catatan' => isset($line['catatan']) && trim((string) $line['catatan']) !== ''
                    ? trim((string) $line['catatan'])
                    : null,
            ];
        });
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
}
