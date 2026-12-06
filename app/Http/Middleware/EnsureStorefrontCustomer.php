<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureStorefrontCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $customer = $request->user();

        if (! $customer instanceof Customer) {
            return response()->json([
                'message' => 'Forbidden: customer account required.',
            ], 403);
        }

        $token = $customer->currentAccessToken();
        if (
            $token !== null
            && $token::class === PersonalAccessToken::class
            && ! $customer->tokenCan('customer')
            && ! $customer->tokenCan('*')
        ) {
            return response()->json([
                'message' => 'Forbidden: invalid customer token scope.',
            ], 403);
        }

        return $next($request);
    }
}
