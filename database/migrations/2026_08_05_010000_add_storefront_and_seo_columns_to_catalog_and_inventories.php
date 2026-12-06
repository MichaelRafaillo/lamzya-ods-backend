<?php

declare(strict_types=1);

use App\Support\SlugGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('slug')->nullable()->after('name');
            $table->string('meta_title')->nullable()->after('status');
            $table->text('meta_description')->nullable()->after('meta_title');
            $table->timestamp('published_at')->nullable()->after('meta_description');
        });

        $products = DB::table('products')->orderBy('id')->get(['id', 'name', 'status', 'created_at']);
        foreach ($products as $row) {
            $slug = SlugGenerator::unique((string) ($row->name ?: 'product'), 'products', 'slug', (int) $row->id);
            $publishedAt = $row->status === 'active' ? ($row->created_at ?? now()) : null;

            DB::table('products')
                ->where('id', $row->id)
                ->update([
                    'slug' => $slug,
                    'published_at' => $publishedAt,
                ]);
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->string('slug')->nullable(false)->change();
            $table->unique('slug');
            $table->index(['status', 'published_at']);
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->string('image_path')->nullable()->after('description');
            $table->string('meta_title')->nullable()->after('status');
            $table->text('meta_description')->nullable()->after('meta_title');
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->decimal('compare_at_price', 12, 2)->nullable()->after('selling_price');
        });

        Schema::table('inventories', function (Blueprint $table): void {
            $table->boolean('is_storefront')->default(true)->after('is_active');
            $table->index(['is_active', 'is_storefront']);
        });
    }

    public function down(): void
    {
        Schema::table('inventories', function (Blueprint $table): void {
            $table->dropIndex(['is_active', 'is_storefront']);
            $table->dropColumn('is_storefront');
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn('compare_at_price');
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->dropColumn(['image_path', 'meta_title', 'meta_description']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex(['status', 'published_at']);
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'meta_title', 'meta_description', 'published_at']);
        });
    }
};
