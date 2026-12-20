<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('brand')->nullable()->after('description');
        });

        Schema::create('sales_channel_providers', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('label');
            $table->string('description')->nullable();
            $table->json('capabilities')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('sales_channel_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('provider_id')->constrained('sales_channel_providers')->cascadeOnDelete();
            $table->string('status')->default('not_connected');
            $table->string('health')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique('provider_id');
        });

        Schema::create('sales_channel_credentials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('sales_channel_connections')->cascadeOnDelete();
            $table->text('app_id')->nullable();
            $table->text('app_secret')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->json('extra')->nullable();
            $table->timestamps();

            $table->unique('connection_id');
        });

        Schema::create('sales_channel_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('sales_channel_connections')->cascadeOnDelete();
            $table->string('type');
            $table->string('external_id');
            $table->string('name')->nullable();
            $table->boolean('is_selected')->default(false);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['connection_id', 'type', 'external_id'], 'sc_assets_unique');
        });

        Schema::create('sales_channel_product_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('sales_channel_connections')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->boolean('is_published')->default(false);
            $table->string('external_id')->nullable();
            $table->string('sync_status')->default('not_synced');
            $table->string('content_hash', 64)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['connection_id', 'product_id', 'product_variant_id'],
                'sc_product_links_unique'
            );
            $table->index(['connection_id', 'sync_status']);
        });

        Schema::create('sales_channel_product_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('sales_channel_connections')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('brand')->nullable();
            $table->json('extra')->nullable();
            $table->timestamps();

            $table->unique(['connection_id', 'product_id'], 'sc_product_overrides_unique');
        });

        Schema::create('sales_channel_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('sales_channel_connections')->cascadeOnDelete();
            $table->string('type')->default('catalog');
            $table->string('status')->default('pending');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('succeeded')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_channel_sync_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sync_run_id')->constrained('sales_channel_sync_runs')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('status')->default('pending');
            $table->text('message')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_channel_tracking_configs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('sales_channel_connections')->cascadeOnDelete();
            $table->boolean('pixel_enabled')->default(false);
            $table->boolean('capi_enabled')->default(false);
            $table->string('pixel_id')->nullable();
            $table->json('event_toggles')->nullable();
            $table->boolean('respect_consent')->default(true);
            $table->timestamps();

            $table->unique('connection_id');
        });

        Schema::create('sales_channel_event_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('sales_channel_connections')->cascadeOnDelete();
            $table->string('event_id');
            $table->string('event_name');
            $table->string('channel')->default('server');
            $table->string('status')->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->json('payload')->nullable();
            $table->text('response')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['connection_id', 'event_id', 'channel'], 'sc_event_deliveries_unique');
            $table->index(['connection_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_channel_event_deliveries');
        Schema::dropIfExists('sales_channel_tracking_configs');
        Schema::dropIfExists('sales_channel_sync_items');
        Schema::dropIfExists('sales_channel_sync_runs');
        Schema::dropIfExists('sales_channel_product_overrides');
        Schema::dropIfExists('sales_channel_product_links');
        Schema::dropIfExists('sales_channel_assets');
        Schema::dropIfExists('sales_channel_credentials');
        Schema::dropIfExists('sales_channel_connections');
        Schema::dropIfExists('sales_channel_providers');

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('brand');
        });
    }
};
