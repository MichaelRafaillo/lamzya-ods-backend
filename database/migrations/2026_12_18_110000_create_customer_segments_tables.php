<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_segments', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('description')->nullable();
            $table->text('query_text');
            $table->json('show_columns')->nullable();
            $table->boolean('is_system')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('name');
            $table->index('is_system');
        });

        Schema::create('customer_segment_customer', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_segment_id')->constrained('customer_segments')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['customer_segment_id', 'customer_id'], 'segment_customer_unique');
            $table->index('customer_id');
        });

        Schema::table('discounts', function (Blueprint $table): void {
            $table->string('customer_eligibility')->default('all')->after('applies_to');
        });

        Schema::create('discount_customer_segment', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('discount_id')->constrained('discounts')->cascadeOnDelete();
            $table->foreignId('customer_segment_id')->constrained('customer_segments')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['discount_id', 'customer_segment_id'], 'discount_segment_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_customer_segment');

        Schema::table('discounts', function (Blueprint $table): void {
            if (Schema::hasColumn('discounts', 'customer_eligibility')) {
                $table->dropColumn('customer_eligibility');
            }
        });

        Schema::dropIfExists('customer_segment_customer');
        Schema::dropIfExists('customer_segments');
    }
};
