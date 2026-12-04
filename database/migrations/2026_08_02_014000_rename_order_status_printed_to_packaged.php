<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('orders')
            ->where('status', 'printed')
            ->update(['status' => 'packaged']);

        DB::table('order_status_histories')
            ->where('from_status', 'printed')
            ->update(['from_status' => 'packaged']);

        DB::table('order_status_histories')
            ->where('to_status', 'printed')
            ->update(['to_status' => 'packaged']);
    }

    public function down(): void
    {
        DB::table('orders')
            ->where('status', 'packaged')
            ->update(['status' => 'printed']);

        DB::table('order_status_histories')
            ->where('from_status', 'packaged')
            ->update(['from_status' => 'printed']);

        DB::table('order_status_histories')
            ->where('to_status', 'packaged')
            ->update(['to_status' => 'printed']);
    }
};
