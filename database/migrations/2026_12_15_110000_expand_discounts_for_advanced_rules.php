<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discounts', function (Blueprint $table): void {
            $table->string('title')->nullable()->after('id');
            $table->string('method')->default('code')->after('title');
            $table->string('class')->default('order')->after('method');
            $table->string('applies_to')->default('all')->after('type');
            $table->boolean('once_per_order')->default(true)->after('max_discount_amount');
            $table->boolean('combines_with_product')->default(false)->after('once_per_order');
            $table->boolean('combines_with_order')->default(false)->after('combines_with_product');
            $table->boolean('combines_with_shipping')->default(false)->after('combines_with_order');
            $table->unsignedInteger('bxgy_buy_quantity')->nullable()->after('combines_with_shipping');
            $table->unsignedInteger('bxgy_get_quantity')->nullable()->after('bxgy_buy_quantity');
            $table->string('bxgy_get_value_type')->nullable()->after('bxgy_get_quantity');
            $table->decimal('bxgy_get_value', 12, 2)->nullable()->after('bxgy_get_value_type');
            $table->index(['method', 'class', 'is_active'], 'discounts_method_class_active_index');
        });

        DB::table('discounts')->orderBy('id')->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('discounts')->where('id', $row->id)->update([
                    'title' => $row->title ?: ($row->code ?: 'Discount'),
                    'method' => 'code',
                    'class' => 'order',
                    'applies_to' => 'all',
                ]);
            }
        });

        Schema::create('discount_collection', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('discount_id')->constrained('discounts')->cascadeOnDelete();
            $table->foreignId('collection_id')->constrained('collections')->cascadeOnDelete();
            $table->string('role')->default('applies');
            $table->timestamps();

            $table->unique(['discount_id', 'collection_id', 'role'], 'discount_collection_unique');
        });

        Schema::create('discount_product', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('discount_id')->constrained('discounts')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('role')->default('applies');
            $table->timestamps();

            $table->unique(['discount_id', 'product_id', 'role'], 'discount_product_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_product');
        Schema::dropIfExists('discount_collection');

        Schema::table('discounts', function (Blueprint $table): void {
            $table->dropIndex('discounts_method_class_active_index');
            $table->dropColumn([
                'title',
                'method',
                'class',
                'applies_to',
                'once_per_order',
                'combines_with_product',
                'combines_with_order',
                'combines_with_shipping',
                'bxgy_buy_quantity',
                'bxgy_get_quantity',
                'bxgy_get_value_type',
                'bxgy_get_value',
            ]);
        });
    }
};
