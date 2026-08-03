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

        if ($user?->username === 'sa' || $user?->hasActiveSubscription()) {
            return $next($request);
        }

        return new JsonResponse([
            'success' => false,
            'message' => 'Masa aktif salon telah berakhir.',
            'code' => 'SUBSCRIPTION_EXPIRED',
            'expired_at' => $user?->subscription_ends_at?->toIso8601String(),
        ], 403);
    }
}
