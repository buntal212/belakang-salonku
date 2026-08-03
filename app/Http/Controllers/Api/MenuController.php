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
        $query = Menu::query();

        if ($request->user()->username !== 'sa') {
            $query->where('flaging', '1');
        }

        $menus = $query
            ->orderByRaw('urut IS NULL')
            ->orderBy('urut')
            ->orderBy('id')
            ->get(['id', 'label', 'icon', 'route', 'urut', 'flaging']);

        return response()->json([
            'success' => true,
            'message' => 'Data menu berhasil diambil.',
            'data' => [
                'menus' => $menus,
            ],
        ]);
    }
}
