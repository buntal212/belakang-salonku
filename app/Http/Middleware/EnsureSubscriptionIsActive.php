<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSubscriptionIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if (! $user->flaging) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Akun Anda sedang tidak aktif.',
                'code' => 'ACCOUNT_INACTIVE',
            ], 403);
        }

        if ($user->isSuperAdmin() || $user->hasActiveSubscription()) {
            return $next($request);
        }

        $salon = $user->currentSalon();

        if ($salon && ! $salon->is_active) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Salon sedang dinonaktifkan oleh administrator.',
                'code' => 'SALON_INACTIVE',
            ], 403);
        }

        return new JsonResponse([
            'success' => false,
            'message' => 'Masa aktif salon telah berakhir.',
            'code' => 'SUBSCRIPTION_EXPIRED',
            'expired_at' => ($salon?->subscription_ends_at ?? $user->subscription_ends_at)?->toIso8601String(),
        ], 403);
    }
}
