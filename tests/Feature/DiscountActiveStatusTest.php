<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DiscountType;
use App\Enums\UserRole;
use App\Models\Discount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DiscountActiveStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);
    }

    public function test_deactivating_forces_disabled_status_even_when_dates_are_in_window(): void
    {
        $discount = Discount::create([
            'code' => 'LIVECODE',
            'type' => DiscountType::FixedAmount,
            'value' => 25,
            'is_active' => true,
            'starts_at' => Carbon::now()->subDay(),
            'ends_at' => Carbon::now()->addDay(),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/discounts/{$discount->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.is_active', true);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/discounts/{$discount->id}", [
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.status', 'disabled');
    }

    public function test_reactivating_restores_active_status_when_dates_allow(): void
    {
        $discount = Discount::create([
            'code' => 'OFFCODE',
            'type' => DiscountType::FixedAmount,
            'value' => 25,
            'is_active' => false,
            'starts_at' => Carbon::now()->subDay(),
            'ends_at' => Carbon::now()->addDay(),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/discounts/{$discount->id}", [
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.status', 'active');
    }
}
