<?php

namespace App\Http\Controllers\Api\V1\PelayananSalon;

use App\Http\Controllers\Controller;
use App\Models\PelayananSalon;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PelayananSalonController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'salon_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $items = $this->accessibleQuery($request)
            ->when($request->user()->username === 'sa', fn (Builder $query) => $query->with('user:id,salon_name'))
            ->when(
                $request->user()->username === 'sa' && ($validated['salon_id'] ?? null),
                fn (Builder $query) => $query->where('user_id', $validated['salon_id']),
            )
            ->when($validated['search'] ?? null, fn (Builder $query, string $search) => $query
                ->where(fn (Builder $query) => $query
                    ->where('nama_pelayanan', 'like', "%{$search}%")))
            ->orderBy('nama_pelayanan')
            ->simplePaginate($validated['per_page'] ?? 20);

        return response()->json([
            'success' => true,
            'data' => [
                'pelayanan' => $items->items(),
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
        $validated = $this->validateData($request);
        $owner = $request->user();

        if ($owner->username === 'sa') {
            $owner = User::findOrFail($validated['salon_id']);
            unset($validated['salon_id']);
        }

        $item = $owner->pelayananSalons()->create($validated);

        return response()->json(['success' => true, 'message' => 'Pelayanan berhasil ditambahkan.', 'data' => ['pelayanan' => $item]], 201);
    }

    public function update(Request $request, PelayananSalon $pelayananSalon): JsonResponse
    {
        $this->authorizeAccess($request, $pelayananSalon);
        $validated = $this->validateData($request, $pelayananSalon);

        if ($request->user()->username === 'sa') {
            $pelayananSalon->user_id = $validated['salon_id'];
            unset($validated['salon_id']);
        }

        $pelayananSalon->fill($validated)->save();

        return response()->json(['success' => true, 'message' => 'Pelayanan berhasil diperbarui.', 'data' => ['pelayanan' => $pelayananSalon->fresh()]]);
    }

    public function destroy(Request $request, PelayananSalon $pelayananSalon): JsonResponse
    {
        $this->authorizeAccess($request, $pelayananSalon);
        $pelayananSalon->delete();

        return response()->json(['success' => true, 'message' => 'Pelayanan berhasil dihapus.']);
    }

    private function accessibleQuery(Request $request): Builder
    {
        return PelayananSalon::query()
            ->when($request->user()->username !== 'sa', fn (Builder $query) => $query->where('user_id', $request->user()->id));
    }

    private function authorizeAccess(Request $request, PelayananSalon $item): void
    {
        abort_unless($request->user()->username === 'sa' || $item->user_id === $request->user()->id, 403, 'Anda tidak dapat mengakses pelayanan salon lain.');
    }

    private function validateData(Request $request, ?PelayananSalon $item = null): array
    {
        return $request->validate([
            'salon_id' => $request->user()->username === 'sa'
                ? ['required', 'integer', Rule::exists('users', 'id')->where(fn ($query) => $query->where('username', '!=', 'sa'))]
                : ['prohibited'],
            'nama_pelayanan' => ['required', 'string', 'max:255'],
            'harga' => ['required', 'numeric', 'min:0'],
        ]);
    }
}
