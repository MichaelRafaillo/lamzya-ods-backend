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
        Schema::create('ai_settings', function (Blueprint $table): void {
            $table->id();
            $table->text('api_key')->nullable();
            $table->string('model', 80)->default('gpt-4o-mini');
            $table->boolean('is_enabled')->default(false);
            $table->text('system_prompt')->nullable();
            $table->timestamps();
        });

        DB::table('ai_settings')->insert([
            'id' => 1,
            'api_key' => null,
            'model' => 'gpt-4o-mini',
            'is_enabled' => false,
            'system_prompt' => 'You are a helpful assistant for the LAMZYA ODS admin dashboard. Help staff with operational questions about orders, catalog, inventory, customers, discounts, and store settings. Be concise and practical. Do not invent order numbers, stock levels, or customer data.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_settings');
    }
};
