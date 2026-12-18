<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_events', function (Blueprint $table): void {
            $table->id();
            $table->timestamp('occurred_at')->index();
            $table->uuid('visitor_id')->index();
            $table->uuid('session_id')->index();
            $table->string('event', 64);
            $table->string('path', 500)->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('cart_token', 100)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['occurred_at', 'event']);
            $table->index(['session_id', 'occurred_at']);
            $table->index(['visitor_id', 'occurred_at']);
            $table->index(['product_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
    }
};
