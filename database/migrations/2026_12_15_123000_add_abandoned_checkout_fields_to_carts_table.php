<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table): void {
            $table->string('email')->nullable()->after('discount_code');
            $table->string('phone')->nullable()->after('email');
            $table->string('first_name')->nullable()->after('phone');
            $table->string('last_name')->nullable()->after('first_name');
            $table->json('shipping_address')->nullable()->after('last_name');
            $table->foreignId('shipping_rate_id')->nullable()->after('shipping_address')
                ->constrained('shipping_rates')->nullOnDelete();
            $table->text('customer_note')->nullable()->after('shipping_rate_id');
            $table->text('admin_note')->nullable()->after('customer_note');
            $table->timestamp('abandoned_at')->nullable()->after('admin_note');
            $table->string('recovery_status', 32)->default('not_recovered')->after('abandoned_at');
            $table->string('email_status', 32)->default('not_sent')->after('recovery_status');
            $table->timestamp('recovery_email_sent_at')->nullable()->after('email_status');
            $table->foreignId('completed_order_id')->nullable()->after('recovery_email_sent_at')
                ->constrained('orders')->nullOnDelete();

            $table->index(['recovery_status', 'abandoned_at']);
            $table->index('email');
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table): void {
            $table->dropIndex(['recovery_status', 'abandoned_at']);
            $table->dropIndex(['email']);
            $table->dropIndex(['phone']);
            $table->dropConstrainedForeignId('completed_order_id');
            $table->dropConstrainedForeignId('shipping_rate_id');
            $table->dropColumn([
                'email',
                'phone',
                'first_name',
                'last_name',
                'shipping_address',
                'customer_note',
                'admin_note',
                'abandoned_at',
                'recovery_status',
                'email_status',
                'recovery_email_sent_at',
            ]);
        });
    }
};
