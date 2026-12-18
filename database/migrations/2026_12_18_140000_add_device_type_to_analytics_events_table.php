<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('analytics_events', function (Blueprint $table): void {
            $table->string('device_type', 32)->nullable()->after('session_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('analytics_events', function (Blueprint $table): void {
            if (Schema::hasColumn('analytics_events', 'device_type')) {
                $table->dropIndex(['device_type']);
                $table->dropColumn('device_type');
            }
        });
    }
};
