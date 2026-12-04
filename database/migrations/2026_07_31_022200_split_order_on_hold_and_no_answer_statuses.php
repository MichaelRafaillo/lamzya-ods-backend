<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('orders')
            ->where('status', 'on_hold_no_answer')
            ->update(['status' => 'on_hold']);

        DB::table('order_status_histories')
            ->where('from_status', 'on_hold_no_answer')
            ->update(['from_status' => 'on_hold']);

        DB::table('order_status_histories')
            ->where('to_status', 'on_hold_no_answer')
            ->update(['to_status' => 'on_hold']);
    }

    public function down(): void
    {
        DB::table('orders')
            ->where('status', 'on_hold')
            ->update(['status' => 'on_hold_no_answer']);

        DB::table('orders')
            ->where('status', 'no_answer')
            ->update(['status' => 'on_hold_no_answer']);

        DB::table('order_status_histories')
            ->whereIn('from_status', ['on_hold', 'no_answer'])
            ->update(['from_status' => 'on_hold_no_answer']);

        DB::table('order_status_histories')
            ->whereIn('to_status', ['on_hold', 'no_answer'])
            ->update(['to_status' => 'on_hold_no_answer']);
    }
};
