<?php

namespace App\Http\Controllers\Api\V1\PelayananSalon;

use App\Http\Controllers\Controller;
use App\Models\PelayananSalon;
use App\Models\Salon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PelayananSalonController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'salon_id' => ['nullable', 'integer', 'exists:salons,id'],
        ]);

        $items = $this->accessibleQuery($request, $validated['salon_id'] ?? null)
            ->with('salon:id,name')
            ->when($validated['search'] ?? null, fn (Builder $query, string $search) => $query
                ->where('nama_pelayanan', 'like', "%{$search}%"))
            ->orderBy('nama_pelayanan')
            ->simplePaginate($validated['per_page'] ?? 20);

        $formatted = collect($items->items())->map(fn (PelayananSalon $item) => $this->formatService($item))->values();

        return response()->json([
            'success' => true,
            'data' => [
                'pelayanan' => $formatted,
                'pagination' => [
                    'current_page' => $items->currentPage(),
                    'per_page' => $items->perPage(),
                    'has_more_pages' => $items->hasMorePages(),
                    'next_page' => $items->hasMorePages() ? $items->currentPage() + 1 : null,
                ],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_if($request->user()->isKasir(), 403, 'Staf kasir tidak dapat menambah layanan.');

        $validated = $this->validateData($request);
        $salon = $this->resolveActiveSalon($request, $validated['salon_id'] ?? null);

        abort_unless($salon, 422, 'Pilih salon terlebih dahulu melalui menu Data Salon.');

        $item = PelayananSalon::create([
            'user_id' => $salon->owner_id,
            'salon_id' => $salon->id,
            'nama_pelayanan' => $validated['nama_pelayanan'],
            'harga' => $validated['harga'],
        ]);

        $item->load('salon:id,name');

        return response()->json([
            'success' => true,
            'message' => 'Pelayanan berhasil ditambahkan.',
            'data' => ['pelayanan' => $this->formatService($item)],
        ], 201);
    }

    public function update(Request $request, PelayananSalon $pelayananSalon): JsonResponse
    {
        abort_if($request->user()->isKasir(), 403, 'Staf kasir tidak dapat mengubah layanan.');

        $this->authorizeAccess($request, $pelayananSalon);
        $validated = $this->validateData($request);

        if ($request->user()->isSuperAdmin()) {
            $salon = $this->resolveActiveSalon($request, $validated['salon_id'] ?? null);
            abort_unless($salon, 422, 'Pilih salon terlebih dahulu melalui menu Data Salon.');
            $pelayananSalon->salon_id = $salon->id;
            $pelayananSalon->user_id = $salon->owner_id;
        }

        $pelayananSalon->nama_pelayanan = $validated['nama_pelayanan'];
        $pelayananSalon->harga = $validated['harga'];
        $pelayananSalon->save();
        $pelayananSalon->load('salon:id,name');

        return response()->json([
            'success' => true,
            'message' => 'Pelayanan berhasil diperbarui.',
            'data' => ['pelayanan' => $this->formatService($pelayananSalon)],
        ]);
    }

    public function destroy(Request $request, PelayananSalon $pelayananSalon): JsonResponse
    {
        abort_if($request->user()->isKasir(), 403, 'Staf kasir tidak dapat menghapus layanan.');

        $this->authorizeAccess($request, $pelayananSalon);
        $pelayananSalon->delete();

        return response()->json(['success' => true, 'message' => 'Pelayanan berhasil dihapus.']);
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

    private function accessibleQuery(Request $request, ?int $explicitSalonId = null): Builder
    {
        $salon = $this->resolveActiveSalon($request, $explicitSalonId);

        if (! $salon) {
            return PelayananSalon::query()->whereRaw('1 = 0');
        }

        return PelayananSalon::query()->where('salon_id', $salon->id);
    }

    private function authorizeAccess(Request $request, PelayananSalon $item): void
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            abort_unless(
                $user->active_salon_id && (int) $item->salon_id === (int) $user->active_salon_id,
                403,
                'Pilih salon yang sesuai terlebih dahulu.',
            );

            return;
        }

        $ownedSalonIds = $user->ownedSalons()->pluck('id')->all();

        abort_unless(
            in_array($item->salon_id, $ownedSalonIds, true),
            403,
            'Anda tidak dapat mengakses pelayanan salon lain.',
        );
    }

    private function validateData(Request $request): array
    {
        return $request->validate([
            'salon_id' => $request->user()->isSuperAdmin()
                ? ['nullable', 'integer', 'exists:salons,id']
                : ['nullable', 'integer'],
            'nama_pelayanan' => ['required', 'string', 'max:255'],
            'harga' => ['required', 'numeric', 'min:0'],
        ]);
    }

    private function formatService(PelayananSalon $item): array
    {
        return [
            'id' => $item->id,
            'user_id' => $item->salon_id ?? $item->user_id,
            'salon_id' => $item->salon_id,
            'nama_pelayanan' => $item->nama_pelayanan,
            'harga' => $item->harga,
            'user' => $item->salon ? [
                'id' => $item->salon->id,
                'salon_name' => $item->salon->name,
            ] : null,
            'created_at' => $item->created_at?->toIso8601String(),
            'updated_at' => $item->updated_at?->toIso8601String(),
        ];
    }
}
