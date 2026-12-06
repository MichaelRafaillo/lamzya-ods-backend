<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DiscountType;
use App\Enums\UserRole;
use App\Models\Discount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscountPercentageLimitTest extends TestCase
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

    public function test_store_rejects_percentage_value_above_100(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/admin/discounts', [
                'code' => 'TOOBIG',
                'type' => DiscountType::Percentage->value,
                'value' => 150,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['value']);

        $this->assertDatabaseMissing('discounts', ['code' => 'TOOBIG']);
    }

    public function test_store_accepts_percentage_value_of_exactly_100_and_fixed_amount_above_100(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/admin/discounts', [
                'code' => 'FULL100',
                'type' => DiscountType::Percentage->value,
                'value' => 100,
            ])
            ->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/admin/discounts', [
                'code' => 'FLAT150',
                'type' => DiscountType::FixedAmount->value,
                'value' => 150,
            ])
            ->assertCreated();
    }

    public function test_update_rejects_percentage_value_above_100_using_stored_type(): void
    {
        $discount = Discount::create([
            'code' => 'PCT20',
            'type' => DiscountType::Percentage,
            'value' => 20,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/discounts/{$discount->id}", [
                'value' => 150,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['value']);

        $this->assertEquals('20.00', $discount->fresh()->value);
    }

    public function test_update_rejects_switching_fixed_amount_to_percentage_when_value_is_above_100(): void
    {
        $discount = Discount::create([
            'code' => 'FLAT200',
            'type' => DiscountType::FixedAmount,
            'value' => 200,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/discounts/{$discount->id}", [
                'type' => DiscountType::Percentage->value,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['value']);

        $this->assertSame(DiscountType::FixedAmount, $discount->fresh()->type);
    }
}
