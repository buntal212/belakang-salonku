<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Http\Controllers\Controller;
use App\Models\Salon;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403, 'Hanya pemilik salon yang dapat mengelola staf kasir.');

        $ownedSalonIds = $user->ownedSalons()->pluck('id');
        $salonId = $request->integer('salon_id') ?: $user->currentSalon()?->id;

        if ($salonId && ! $ownedSalonIds->contains($salonId)) {
            abort(403, 'Anda tidak memiliki akses ke cabang salon ini.');
        }

        $staff = User::query()
            ->where('role', 'kasir')
            ->when($salonId, fn ($q) => $q->where('salon_id', $salonId), fn ($q) => $q->whereIn('salon_id', $ownedSalonIds))
            ->with('assignedSalon:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (User $member) => $this->formatStaff($member));

        return response()->json([
            'success' => true,
            'data' => [
                'staff' => $staff,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403, 'Hanya pemilik salon yang dapat menambah staf kasir.');

        $ownedSalonIds = $user->ownedSalons()->pluck('id')->all();
        $defaultSalonId = $user->currentSalon()?->id;

        $validated = $request->validate([
            'salon_id' => ['nullable', 'integer', Rule::in($ownedSalonIds)],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:4', 'max:255', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:6'],
        ], [
            'name.required' => 'Nama staf kasir wajib diisi.',
            'username.required' => 'Username wajib diisi.',
            'username.min' => 'Username minimal 4 karakter.',
            'username.unique' => 'Username sudah digunakan.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email belum benar.',
            'email.unique' => 'Email sudah digunakan.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 6 karakter.',
        ]);

        $targetSalonId = $validated['salon_id'] ?? $defaultSalonId;
        $salon = Salon::findOrFail($targetSalonId);

        $member = User::create([
            'role' => 'kasir',
            'salon_id' => $salon->id,
            'active_salon_id' => $salon->id,
            'salon_name' => $salon->name,
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'address' => $salon->address,
            'password' => $validated['password'],
            'pass' => $validated['password'],
            'flaging' => true,
        ]);

        $member->load('assignedSalon:id,name');

        return response()->json([
            'success' => true,
            'message' => 'Akun staf kasir berhasil ditambahkan.',
            'data' => [
                'staff' => $this->formatStaff($member),
            ],
        ], 201);
    }

    public function update(Request $request, User $staff): JsonResponse
    {
        $user = $request->user();
        $ownedSalonIds = $user->ownedSalons()->pluck('id')->all();

        abort_unless(
            $user->isOwner() && $staff->isKasir() && in_array($staff->salon_id, $ownedSalonIds, true),
            403,
            'Anda tidak berhak mengubah staf kasir ini.',
        );

        $validated = $request->validate([
            'salon_id' => ['nullable', 'integer', Rule::in($ownedSalonIds)],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:4', 'max:255', Rule::unique('users', 'username')->ignore($staff->id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($staff->id)],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'min:6'],
            'flaging' => ['nullable', 'boolean'],
        ]);

        $targetSalonId = $validated['salon_id'] ?? $staff->salon_id;
        $salon = Salon::findOrFail($targetSalonId);

        $staff->fill([
            'salon_id' => $salon->id,
            'active_salon_id' => $salon->id,
            'salon_name' => $salon->name,
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'flaging' => array_key_exists('flaging', $validated) ? (bool) $validated['flaging'] : $staff->flaging,
        ]);

        if (! empty($validated['password'])) {
            $staff->password = $validated['password'];
            $staff->pass = $validated['password'];
        }

        $staff->save();

        if (! $staff->flaging) {
            $staff->tokens()->delete();
        }

        $staff->load('assignedSalon:id,name');

        return response()->json([
            'success' => true,
            'message' => 'Data staf kasir berhasil diperbarui.',
            'data' => [
                'staff' => $this->formatStaff($staff),
            ],
        ]);
    }

    public function destroy(Request $request, User $staff): JsonResponse
    {
        $user = $request->user();
        $ownedSalonIds = $user->ownedSalons()->pluck('id')->all();

        abort_unless(
            $user->isOwner() && $staff->isKasir() && in_array($staff->salon_id, $ownedSalonIds, true),
            403,
            'Anda tidak berhak menghapus staf kasir ini.',
        );

        $staff->tokens()->delete();
        $staff->delete();

        return response()->json([
            'success' => true,
            'message' => 'Akun staf kasir berhasil dihapus.',
        ]);
    }

    private function formatStaff(User $member): array
    {
        return [
            'id' => $member->id,
            'name' => $member->name,
            'username' => $member->username,
            'email' => $member->email,
            'phone' => $member->phone,
            'role' => $member->role,
            'flaging' => (bool) $member->flaging,
            'salon_id' => $member->salon_id,
            'salon_name' => $member->assignedSalon?->name ?? $member->salon_name,
            'created_at' => $member->created_at?->toIso8601String(),
        ];
    }
}
