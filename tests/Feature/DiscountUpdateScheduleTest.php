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

class DiscountUpdateScheduleTest extends TestCase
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

    public function test_update_rejects_ends_at_before_the_stored_starts_at(): void
    {
        $discount = Discount::create([
            'code' => 'WINDOW1',
            'type' => DiscountType::FixedAmount,
            'value' => 50,
            'starts_at' => Carbon::parse('2027-01-10 00:00:00'),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/discounts/{$discount->id}", [
                'ends_at' => '2027-01-05 00:00:00',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ends_at']);
    }

    public function test_update_rejects_starts_at_moved_after_the_stored_ends_at(): void
    {
        $discount = Discount::create([
            'code' => 'WINDOW2',
            'type' => DiscountType::FixedAmount,
            'value' => 50,
            'ends_at' => Carbon::parse('2027-02-01 00:00:00'),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/discounts/{$discount->id}", [
                'starts_at' => '2027-03-01 00:00:00',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ends_at']);
    }

    public function test_update_accepts_a_valid_window_and_clearing_the_end_date(): void
    {
        $discount = Discount::create([
            'code' => 'WINDOW3',
            'type' => DiscountType::FixedAmount,
            'value' => 50,
            'starts_at' => Carbon::parse('2027-01-10 00:00:00'),
            'ends_at' => Carbon::parse('2027-01-20 00:00:00'),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/discounts/{$discount->id}", [
                'ends_at' => '2027-01-15 00:00:00',
            ])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/discounts/{$discount->id}", [
                'ends_at' => null,
            ])
            ->assertOk();
    }
}
