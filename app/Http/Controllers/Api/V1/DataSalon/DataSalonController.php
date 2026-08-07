<?php

namespace App\Http\Controllers\Api\V1\DataSalon;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DataSalonController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->username === 'sa', 403, 'Akses hanya untuk super admin.');

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $salons = User::query()
            ->where('username', '!=', 'sa')
            ->whereNotNull('salon_name')
            ->when($validated['search'] ?? null, function ($query, string $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('salon_name', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('salon_name')
            ->simplePaginate($validated['per_page'] ?? 15, [
                'id', 'username', 'name', 'salon_name', 'email', 'phone', 'address',
                'receipt_footer_title', 'receipt_footer_message', 'flaging',
                'subscription_started_at', 'subscription_ends_at', 'created_at',
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Data salon berhasil diambil.',
            'data' => [
                'salons' => $salons->items(),
                'pagination' => [
                    'current_page' => $salons->currentPage(),
                    'per_page' => $salons->perPage(),
                    'has_more_pages' => $salons->hasMorePages(),
                    'next_page' => $salons->hasMorePages() ? $salons->currentPage() + 1 : null,
                ],
            ],
        ]);
    }
}
