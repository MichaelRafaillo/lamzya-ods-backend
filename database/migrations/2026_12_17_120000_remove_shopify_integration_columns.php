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
        if (Schema::hasColumn('orders', 'shopify_ordered_at') && ! Schema::hasColumn('orders', 'ordered_at')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->timestamp('ordered_at')->nullable()->after('name')->index();
            });

            DB::table('orders')->update([
                'ordered_at' => DB::raw('COALESCE(shopify_ordered_at, created_at)'),
            ]);

            Schema::table('orders', function (Blueprint $table): void {
                $table->dropIndex(['shopify_ordered_at']);
                $table->dropColumn('shopify_ordered_at');
            });
        } elseif (Schema::hasColumn('orders', 'ordered_at')) {
            DB::table('orders')
                ->whereNull('ordered_at')
                ->update(['ordered_at' => DB::raw('created_at')]);
        }

        DB::table('orders')
            ->where('payment_method', 'shopify_prepaid')
            ->update(['payment_method' => 'prepaid']);

        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'shopify_gid')) {
                $table->dropUnique(['shopify_gid']);
                $table->dropColumn('shopify_gid');
            }
            if (Schema::hasColumn('orders', 'shopify_order_number')) {
                $table->dropColumn('shopify_order_number');
            }
        });

        Schema::table('order_items', function (Blueprint $table): void {
            if (Schema::hasColumn('order_items', 'shopify_line_item_gid')) {
                $table->dropColumn('shopify_line_item_gid');
            }
        });

        Schema::table('customers', function (Blueprint $table): void {
            if (Schema::hasColumn('customers', 'shopify_gid')) {
                $table->dropUnique(['shopify_gid']);
                $table->dropColumn('shopify_gid');
            }
        });

        Schema::table('customer_addresses', function (Blueprint $table): void {
            if (Schema::hasColumn('customer_addresses', 'shopify_gid')) {
                $table->dropUnique(['shopify_gid']);
                $table->dropColumn('shopify_gid');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            if (! Schema::hasColumn('customers', 'shopify_gid')) {
                $table->string('shopify_gid')->nullable()->unique();
            }
        });

        Schema::table('customer_addresses', function (Blueprint $table): void {
            if (! Schema::hasColumn('customer_addresses', 'shopify_gid')) {
                $table->string('shopify_gid')->nullable()->unique();
            }
        });

        Schema::table('order_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('order_items', 'shopify_line_item_gid')) {
                $table->string('shopify_line_item_gid')->nullable();
            }
        });

        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'shopify_gid')) {
                $table->string('shopify_gid')->nullable()->unique();
            }
            if (! Schema::hasColumn('orders', 'shopify_order_number')) {
                $table->string('shopify_order_number')->nullable();
            }
            if (! Schema::hasColumn('orders', 'shopify_ordered_at') && Schema::hasColumn('orders', 'ordered_at')) {
                $table->timestamp('shopify_ordered_at')->nullable()->index();
            }
        });

        if (Schema::hasColumn('orders', 'ordered_at') && Schema::hasColumn('orders', 'shopify_ordered_at')) {
            DB::table('orders')->update([
                'shopify_ordered_at' => DB::raw('ordered_at'),
            ]);

            Schema::table('orders', function (Blueprint $table): void {
                $table->dropColumn('ordered_at');
            });
        }

        DB::table('orders')
            ->where('payment_method', 'prepaid')
            ->update(['payment_method' => 'shopify_prepaid']);
    }
};
