<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->is_active) {
            return response()->json([
                'message' => 'Forbidden: staff access required.',
            ], 403);
        }

        $token = $user->currentAccessToken();
        if (
            $token !== null
            && $token::class === PersonalAccessToken::class
            && ! $user->tokenCan('staff')
            && ! $user->tokenCan('*')
        ) {
            return response()->json([
                'message' => 'Forbidden: invalid staff token scope.',
            ], 403);
        }

        return $next($request);
    }
}
