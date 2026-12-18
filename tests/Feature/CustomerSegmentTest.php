<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DiscountClass;
use App\Enums\DiscountCustomerEligibility;
use App\Enums\DiscountMethod;
use App\Enums\DiscountType;
use App\Enums\EmailMarketingState;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\CustomerSegment;
use App\Models\Discount;
use App\Models\Order;
use App\Models\User;
use App\Services\Checkout\DiscountEngine;
use App\Services\Customers\CustomerSegmentMembershipService;
use Database\Seeders\CustomerSegmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerSegmentTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->editor = User::query()->create([
            'name' => 'Segment Editor',
            'username' => 'segment_editor',
            'email' => 'segment_editor@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Editor,
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->editor);
    }

    public function test_can_create_preview_and_list_segments(): void
    {
        $buyer = Customer::factory()->create([
            'email_marketing_state' => EmailMarketingState::Subscribed,
        ]);
        Customer::factory()->create([
            'email_marketing_state' => EmailMarketingState::NotSubscribed,
        ]);

        Order::factory()->create([
            'customer_id' => $buyer->id,
            'total_price' => 100,
        ]);

        $query = <<<'SQL'
FROM customers
SHOW customer_name, email_subscription_status, number_of_orders, amount_spent
WHERE number_of_orders >= 1
SQL;

        $preview = $this->postJson('/api/customer-segments/preview', [
            'query_text' => $query,
        ]);

        $preview->assertOk()
            ->assertJsonPath('data.count', 1);

        $create = $this->postJson('/api/customer-segments', [
            'name' => 'Buyers',
            'description' => 'Purchased at least once',
            'query_text' => $query,
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.name', 'Buyers')
            ->assertJsonPath('data.customers_count', 1);

        $segmentId = (int) $create->json('data.id');

        $this->getJson('/api/customer-segments')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Buyers']);

        $this->getJson("/api/customer-segments/{$segmentId}")
            ->assertOk()
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.customers.data.0.id', $buyer->id);

        $this->getJson("/api/customers?segment_id={$segmentId}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $buyer->id);
    }

    public function test_system_segments_seed_and_cannot_be_deleted(): void
    {
        $this->seed(CustomerSegmentSeeder::class);

        $segment = CustomerSegment::query()->where('is_system', true)->first();
        $this->assertNotNull($segment);

        $this->deleteJson("/api/customer-segments/{$segment->id}")
            ->assertStatus(422);

        $dup = $this->postJson("/api/customer-segments/{$segment->id}/duplicate");
        $dup->assertCreated()
            ->assertJsonPath('data.is_system', false);
    }

    public function test_discount_respects_segment_eligibility(): void
    {
        $member = Customer::factory()->create([
            'email_marketing_state' => EmailMarketingState::Subscribed,
        ]);
        $outsider = Customer::factory()->create([
            'email_marketing_state' => EmailMarketingState::NotSubscribed,
        ]);

        $segment = CustomerSegment::query()->create([
            'name' => 'Subscribers',
            'query_text' => "FROM customers\nWHERE email_subscription_status = 'subscribed'",
            'show_columns' => ['customer_name', 'email_subscription_status'],
            'is_system' => false,
            'created_by' => $this->editor->id,
        ]);

        app(CustomerSegmentMembershipService::class)->syncSegment($segment);

        $discount = Discount::query()->create([
            'title' => 'Segment only',
            'method' => DiscountMethod::Code->value,
            'class' => DiscountClass::Order->value,
            'code' => 'SEG10',
            'type' => DiscountType::Percentage->value,
            'applies_to' => 'all',
            'customer_eligibility' => DiscountCustomerEligibility::SpecificSegments->value,
            'value' => 10,
            'is_active' => true,
        ]);
        $discount->customerSegments()->sync([$segment->id]);
        $discount->load('customerSegments');

        $engine = app(DiscountEngine::class);
        $lines = [[
            'key' => '1',
            'product_id' => null,
            'collection_ids' => [],
            'quantity' => 1,
            'unit_price' => 100.0,
            'line_subtotal' => 100.0,
        ]];

        $forMember = $engine->resolve($lines, 100.0, 0.0, 'SEG10', false, $member);
        $this->assertSame(10.0, $forMember['merchandise_discount']);
        $this->assertNull($forMember['discount_error']);

        $forOutsider = $engine->resolve($lines, 100.0, 0.0, 'SEG10', false, $outsider);
        $this->assertSame(0.0, $forOutsider['merchandise_discount']);
        $this->assertNotNull($forOutsider['discount_error']);

        $forGuest = $engine->resolve($lines, 100.0, 0.0, 'SEG10', false, null);
        $this->assertSame(0.0, $forGuest['merchandise_discount']);
    }

    public function test_can_create_discount_with_segment_targeting(): void
    {
        $segment = CustomerSegment::query()->create([
            'name' => 'All emails',
            'query_text' => "FROM customers\nWHERE email IS NOT NULL",
            'show_columns' => ['customer_name', 'email'],
            'is_system' => false,
        ]);

        $create = $this->postJson('/api/discounts', [
            'title' => 'VIP 15',
            'method' => DiscountMethod::Code->value,
            'class' => DiscountClass::Order->value,
            'code' => 'VIP15',
            'type' => DiscountType::Percentage->value,
            'applies_to' => 'all',
            'customer_eligibility' => DiscountCustomerEligibility::SpecificSegments->value,
            'customer_segment_ids' => [$segment->id],
            'value' => 15,
            'is_active' => true,
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.customer_eligibility', 'specific_segments')
            ->assertJsonPath('data.customer_segment_ids.0', $segment->id);
    }
}
