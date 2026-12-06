<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('password')->nullable()->after('email');
            $table->timestamp('email_verified_at')->nullable()->after('password');
            $table->rememberToken()->after('default_address_id');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->string('stock_state')->default('none')->after('inventory_id');
            $table->string('discount_code')->nullable()->after('total_discounts');
            $table->json('shipping_rate_snapshot')->nullable()->after('shipping_address_snapshot');
            $table->string('guest_token', 64)->nullable()->unique()->after('number');

            $table->index('stock_state');
        });

        Schema::create('shipping_rates', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('territory_code', 3)->default('EG');
            $table->json('zone_codes')->nullable();
            $table->string('shipment_method');
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('free_shipping_threshold', 12, 2)->nullable();
            $table->unsignedSmallInteger('estimated_days_min')->nullable();
            $table->unsignedSmallInteger('estimated_days_max')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'territory_code', 'sort_order']);
        });

        Schema::create('discounts', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('type');
            $table->decimal('value', 12, 2);
            $table->decimal('min_subtotal', 12, 2)->nullable();
            $table->decimal('max_discount_amount', 12, 2)->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'ends_at']);
        });

        Schema::create('carts', function (Blueprint $table): void {
            $table->id();
            $table->string('token', 64)->unique();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('discount_code')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index('customer_id');
        });

        Schema::create('cart_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();

            $table->unique(['cart_id', 'variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');
        Schema::dropIfExists('discounts');
        Schema::dropIfExists('shipping_rates');

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['stock_state']);
            $table->dropUnique(['guest_token']);
            $table->dropColumn(['stock_state', 'discount_code', 'shipping_rate_snapshot', 'guest_token']);
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn(['password', 'email_verified_at', 'remember_token']);
        });
    }
};
