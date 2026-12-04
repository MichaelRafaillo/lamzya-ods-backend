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
        Schema::table('orders', function (Blueprint $table): void {
            $table->boolean('is_paid')->default(false)->after('payment_method');
            $table->index('is_paid');
        });

        DB::table('orders')
            ->where('status', 'paid')
            ->orWhere('payment_method', 'shopify_prepaid')
            ->orWhere(function ($query): void {
                $query
                    ->where('payment_method', 'bosta_cod')
                    ->where('bosta_cod_collected', true);
            })
            ->update(['is_paid' => true]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['is_paid']);
            $table->dropColumn('is_paid');
        });
    }
};
