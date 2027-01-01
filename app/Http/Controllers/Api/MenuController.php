<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Menu::query();

        if (! $user->isSuperAdmin()) {
            $query->where('flaging', '1')
                ->whereNotIn('route', ['/data-salon', '/salons']);
        }

        if ($user->isKasir()) {
            $query->whereIn('route', ['/kasir', '/profil', '/pelayanan-salon']);
        }

        $menus = $query
            ->orderByRaw('urut IS NULL')
            ->orderBy('urut')
            ->orderBy('id')
            ->get(['id', 'label', 'icon', 'route', 'urut', 'flaging'])
            ->values();

        if (! $user->isKasir()) {
            $existingRoutes = $menus->pluck('route')->all();

            if (! in_array('/beban', $existingRoutes, true)) {
                $menus->push([
                    'id' => 'virtual-beban',
                    'label' => 'Catat Beban',
                    'icon' => 'receipt_long',
                    'route' => '/beban',
                    'urut' => 90,
                    'flaging' => '1',
                ]);
            }

            if (! in_array('/langganan', $existingRoutes, true)) {
                $menus->push([
                    'id' => 'virtual-langganan',
                    'label' => 'Langganan',
                    'icon' => 'workspace_premium',
                    'route' => '/langganan',
                    'urut' => 93,
                    'flaging' => '1',
                ]);
            }
        }

        if ($user->isOwner()) {
            $existingRoutes = $menus->pluck('route')->all();

            if (! in_array('/staf', $existingRoutes, true)) {
                $menus->push([
                    'id' => 'virtual-staf',
                    'label' => 'Staf Kasir',
                    'icon' => 'badge',
                    'route' => '/staf',
                    'urut' => 91,
                    'flaging' => '1',
                ]);
            }

            if (! in_array('/pengaturan', $existingRoutes, true)) {
                $menus->push([
                    'id' => 'virtual-pengaturan',
                    'label' => 'Pengaturan',
                    'icon' => 'settings',
                    'route' => '/pengaturan',
                    'urut' => 92,
                    'flaging' => '1',
                ]);
            }
        }

        $routeOrder = [
            '/data-salon' => 10,
            '/salons' => 10,
            '/kasir' => 20,
            '/beban' => 30,
            '/laporan' => 40,
            '/pelayanan-salon' => 50,
            '/staf' => 60,
            '/langganan' => 65,
            '/pengaturan' => 70,
            '/profil' => 80,
            '/profile' => 80,
        ];

        $sortedMenus = $menus
            ->sortBy(function ($menu) use ($routeOrder) {
                $route = is_array($menu) ? ($menu['route'] ?? '') : ($menu->route ?? '');
                $fallback = is_array($menu) ? ($menu['urut'] ?? 999) : ($menu->urut ?? 999);

                return $routeOrder[$route] ?? (100 + (int) $fallback);
            })
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Data menu berhasil diambil.',
            'data' => [
                'menus' => $sortedMenus,
            ],
        ]);
    }
}
