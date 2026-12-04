<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('orders', 'currency_code')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->dropColumn('currency_code');
            });
        }

        if (Schema::hasColumn('customers', 'market_currency_code')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->dropColumn('market_currency_code');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('orders', 'currency_code')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->string('currency_code', 3)->default('EGP')->after('shipping_address_snapshot');
            });
        }

        if (! Schema::hasColumn('customers', 'market_currency_code')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->string('market_currency_code', 3)->nullable()->after('tags');
            });
        }
    }
};
