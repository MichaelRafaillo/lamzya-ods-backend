<?php

declare(strict_types=1);

namespace App\Services\Customers;

use App\Enums\EmailMarketingState;
use App\Models\Cart;
use App\Models\Customer;
use App\Services\Admin\AppLogService;
use App\Services\Cart\CartService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class StorefrontCustomerAuthService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly AppLogService $appLogs,
    ) {}

    /**
     * @param  array{
     *     first_name: string,
     *     last_name?: string|null,
     *     email: string,
     *     phone?: string|null,
     *     password: string,
     *     accepts_marketing?: bool,
     *     device_name?: string|null
     * }  $data
     * @return array{customer: Customer, token: string, cart: Cart|null}
     */
    public function register(array $data, ?string $guestCartToken = null): array
    {
        return DB::transaction(function () use ($data, $guestCartToken): array {
            $email = strtolower(trim($data['email']));

            $existing = Customer::query()->where('email', $email)->lockForUpdate()->first();

            if ($existing && filled($existing->password)) {
                throw ValidationException::withMessages([
                    'email' => ['An account with this email already exists.'],
                ]);
            }

            $marketing = ! empty($data['accepts_marketing'])
                ? EmailMarketingState::Subscribed->value
                : EmailMarketingState::NotSubscribed->value;

            if ($existing) {
                $existing->update([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'] ?? $existing->last_name,
                    'phone' => $data['phone'] ?? $existing->phone,
                    'password' => $data['password'],
                    'email_marketing_state' => $marketing,
                ]);
                $customer = $existing->refresh();
                $this->appLogs->info($customer, 'Guest customer upgraded to storefront account', $customer->email);
            } else {
                $customer = Customer::query()->create([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'] ?? null,
                    'email' => $email,
                    'phone' => $data['phone'] ?? null,
                    'password' => $data['password'],
                    'email_marketing_state' => $marketing,
                ]);
                $this->appLogs->info($customer, 'Storefront customer registered', $customer->email);
            }

            $cart = $this->cartService->mergeGuestCartIntoCustomer($guestCartToken, $customer);
            $token = $customer->createToken($data['device_name'] ?? 'storefront', ['customer'])->plainTextToken;

            return [
                'customer' => $customer->load(['defaultAddress', 'addresses']),
                'token' => $token,
                'cart' => $cart,
            ];
        });
    }

    /**
     * @return array{customer: Customer, token: string, cart: Cart|null}
     */
    public function login(
        string $email,
        string $password,
        ?string $deviceName = null,
        ?string $guestCartToken = null,
    ): array {
        $normalizedEmail = strtolower(trim($email));
        $customer = Customer::query()->where('email', $normalizedEmail)->first();

        if (! $customer || blank($customer->password) || ! Hash::check($password, (string) $customer->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $cart = $this->cartService->mergeGuestCartIntoCustomer($guestCartToken, $customer);
        $token = $customer->createToken($deviceName ?: 'storefront', ['customer'])->plainTextToken;

        return [
            'customer' => $customer->load(['defaultAddress', 'addresses']),
            'token' => $token,
            'cart' => $cart,
        ];
    }

    public function logout(Customer $customer): void
    {
        $customer->currentAccessToken()?->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data): Customer {
            if (array_key_exists('email', $data) && filled($data['email'])) {
                $data['email'] = strtolower(trim((string) $data['email']));
            }

            if (array_key_exists('password', $data) && blank($data['password'])) {
                unset($data['password']);
            }

            if (array_key_exists('accepts_marketing', $data)) {
                $data['email_marketing_state'] = $data['accepts_marketing']
                    ? EmailMarketingState::Subscribed->value
                    : EmailMarketingState::NotSubscribed->value;
                unset($data['accepts_marketing']);
            }

            $customer->update($data);

            return $customer->refresh()->load(['defaultAddress', 'addresses']);
        });
    }
}
