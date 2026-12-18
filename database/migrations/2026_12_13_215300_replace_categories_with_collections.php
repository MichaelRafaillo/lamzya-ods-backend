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
        if (! Schema::hasTable('collections')) {
            Schema::create('collections', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('subtitle')->nullable();
                $table->text('description')->nullable();
                $table->string('image_path')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('status')->default('active');
                $table->string('type')->default('manual');
                $table->string('match')->default('all');
                $table->string('sort')->default('manual');
                $table->string('meta_title')->nullable();
                $table->text('meta_description')->nullable();
                $table->timestamps();

                $table->index(['status', 'sort_order']);
                $table->index('type');
            });
        }

        if (! Schema::hasTable('collection_product')) {
            Schema::create('collection_product', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();

                $table->unique(['collection_id', 'product_id']);
                $table->index(['product_id', 'collection_id']);
            });
        }

        if (! Schema::hasTable('collection_rules')) {
            Schema::create('collection_rules', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
                $table->string('column');
                $table->string('operator');
                $table->string('value');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['collection_id', 'sort_order']);
            });
        }

        if (Schema::hasTable('categories')) {
            $categories = DB::table('categories')->orderBy('id')->get();

            foreach ($categories as $category) {
                $exists = DB::table('collections')->where('id', $category->id)->exists();
                if ($exists) {
                    continue;
                }

                DB::table('collections')->insert([
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'subtitle' => null,
                    'description' => $category->description ?? null,
                    'image_path' => $category->image_path ?? null,
                    'sort_order' => $category->sort_order ?? 0,
                    'status' => $category->status ?? 'active',
                    'type' => 'manual',
                    'match' => 'all',
                    'sort' => 'manual',
                    'meta_title' => $category->meta_title ?? null,
                    'meta_description' => $category->meta_description ?? null,
                    'created_at' => $category->created_at ?? now(),
                    'updated_at' => $category->updated_at ?? now(),
                ]);
            }

            $maxId = (int) DB::table('collections')->max('id');
            if ($maxId > 0 && Schema::getConnection()->getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE collections AUTO_INCREMENT = '.($maxId + 1));
            }

            if (Schema::hasColumn('products', 'category_id')) {
                $products = DB::table('products')->whereNotNull('category_id')->get(['id', 'category_id']);
                $now = now();
                foreach ($products as $index => $product) {
                    $exists = DB::table('collection_product')
                        ->where('collection_id', $product->category_id)
                        ->where('product_id', $product->id)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    DB::table('collection_product')->insert([
                        'collection_id' => $product->category_id,
                        'product_id' => $product->id,
                        'position' => $index,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        if (Schema::hasColumn('products', 'category_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropForeign(['category_id']);
            });

            $driver = Schema::getConnection()->getDriverName();
            if ($driver === 'mysql') {
                $indexExists = collect(DB::select('SHOW INDEX FROM products WHERE Key_name = ?', [
                    'products_category_id_status_index',
                ]))->isNotEmpty();

                if ($indexExists) {
                    Schema::table('products', function (Blueprint $table): void {
                        $table->dropIndex('products_category_id_status_index');
                    });
                }
            } elseif ($driver === 'sqlite') {
                Schema::table('products', function (Blueprint $table): void {
                    $table->dropIndex(['category_id', 'status']);
                });
            }

            Schema::table('products', function (Blueprint $table): void {
                $table->dropColumn('category_id');
            });
        }

        Schema::dropIfExists('categories');
    }

    public function down(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status')->default('active');
            $table->string('meta_title')->nullable();
            $table->text('meta_description')->nullable();
            $table->timestamps();
            $table->index(['status', 'sort_order']);
        });

        $collections = DB::table('collections')->orderBy('id')->get();
        foreach ($collections as $collection) {
            DB::table('categories')->insert([
                'id' => $collection->id,
                'name' => $collection->name,
                'slug' => $collection->slug,
                'description' => $collection->description,
                'image_path' => $collection->image_path,
                'sort_order' => $collection->sort_order,
                'status' => $collection->status,
                'meta_title' => $collection->meta_title,
                'meta_description' => $collection->meta_description,
                'created_at' => $collection->created_at,
                'updated_at' => $collection->updated_at,
            ]);
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
        });

        $firstMembership = DB::table('collection_product')
            ->orderBy('id')
            ->get()
            ->unique('product_id');

        foreach ($firstMembership as $row) {
            DB::table('products')->where('id', $row->product_id)->update([
                'category_id' => $row->collection_id,
            ]);
        }

        Schema::dropIfExists('collection_rules');
        Schema::dropIfExists('collection_product');
        Schema::dropIfExists('collections');
    }
};
