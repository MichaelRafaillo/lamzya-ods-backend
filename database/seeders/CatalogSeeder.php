<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CollectionStatus;
use App\Enums\CollectionType;
use App\Enums\ProductStatus;
use App\Enums\VariantStatus;
use App\Models\Collection;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\StorefrontCache;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $warehouse = Inventory::query()->updateOrCreate(
            ['code' => 'MAIN'],
            [
                'name' => 'Main Storefront Warehouse',
                'address' => 'Cairo',
                'is_active' => true,
                'is_storefront' => true,
            ],
        );

        $collections = [
            [
                'name' => 'Necklaces',
                'slug' => 'necklaces',
                'subtitle' => 'Chains and pendants in quiet silver',
                'description' => 'Layerable sterling pieces for every neckline — from fine daily chains to statement pendants.',
                'sort_order' => 10,
            ],
            [
                'name' => 'Rings',
                'slug' => 'rings',
                'subtitle' => 'Bands shaped for everyday wear',
                'description' => 'Stackable and solitary rings in polished and brushed silver finishes.',
                'sort_order' => 20,
            ],
            [
                'name' => 'Bracelets',
                'slug' => 'bracelets',
                'subtitle' => 'Cuffs, chains, and soft links',
                'description' => 'Wrist pieces with weight and movement — from slim chains to open cuffs.',
                'sort_order' => 30,
            ],
            [
                'name' => 'Earrings',
                'slug' => 'earrings',
                'subtitle' => 'Studs, hoops, and drops',
                'description' => 'Light silver earrings designed to catch soft light without overpowering the face.',
                'sort_order' => 40,
            ],
            [
                'name' => 'Anklets',
                'slug' => 'anklets',
                'subtitle' => 'Delicate links for warm weather',
                'description' => 'Fine anklets meant for bare feet, linen, and unhurried summer days.',
                'sort_order' => 50,
            ],
            [
                'name' => 'Gifts under 800',
                'slug' => 'gifts-under-800',
                'subtitle' => 'Thoughtful silver under EGP 800',
                'description' => 'Accessible sterling pieces ready for birthdays, thank-yous, and quiet celebrations.',
                'sort_order' => 60,
            ],
        ];

        /** @var array<string, Collection> $collectionMap */
        $collectionMap = [];

        foreach ($collections as $payload) {
            $collectionMap[$payload['slug']] = Collection::query()->updateOrCreate(
                ['slug' => $payload['slug']],
                [
                    'name' => $payload['name'],
                    'subtitle' => $payload['subtitle'],
                    'description' => $payload['description'],
                    'sort_order' => $payload['sort_order'],
                    'status' => CollectionStatus::Active,
                    'type' => CollectionType::Manual,
                    'match' => 'all',
                    'sort' => 'manual',
                    'meta_title' => $payload['name'].' | Lamzya Silver',
                    'meta_description' => $payload['subtitle'],
                ],
            );
        }

        // Retire legacy demo collections from the old category set.
        Collection::query()
            ->whereIn('slug', ['decoration', 'kitchen-tools'])
            ->update(['status' => CollectionStatus::Inactive]);

        $products = [
            [
                'name' => 'Moonlight Pendant Necklace',
                'slug' => 'moonlight-pendant-necklace',
                'description' => 'A slim cable chain with a softly brushed circular pendant.',
                'price' => 950,
                'compare' => 1100,
                'sku' => 'SLV-NCK-001',
                'collections' => ['necklaces'],
            ],
            [
                'name' => 'Baroque Pearl Necklace',
                'slug' => 'baroque-pearl-necklace',
                'description' => 'Sterling links interrupted by irregular freshwater pearls.',
                'price' => 1450,
                'compare' => null,
                'sku' => 'SLV-NCK-002',
                'collections' => ['necklaces'],
            ],
            [
                'name' => 'Paperclip Chain Necklace',
                'slug' => 'paperclip-chain-necklace',
                'description' => 'Elongated links with a mirror polish for everyday layering.',
                'price' => 780,
                'compare' => 890,
                'sku' => 'SLV-NCK-003',
                'collections' => ['necklaces', 'gifts-under-800'],
            ],
            [
                'name' => 'Signet Ring',
                'slug' => 'signet-ring',
                'description' => 'A classic oval face with a satin finish and solid band.',
                'price' => 1200,
                'compare' => null,
                'sku' => 'SLV-RNG-001',
                'collections' => ['rings'],
            ],
            [
                'name' => 'Twisted Band Ring',
                'slug' => 'twisted-band-ring',
                'description' => 'Two strands of silver wound into a continuous stackable band.',
                'price' => 620,
                'compare' => 720,
                'sku' => 'SLV-RNG-002',
                'collections' => ['rings', 'gifts-under-800'],
            ],
            [
                'name' => 'Open Wave Ring',
                'slug' => 'open-wave-ring',
                'description' => 'An open silhouette with a soft wave along the outer edge.',
                'price' => 540,
                'compare' => null,
                'sku' => 'SLV-RNG-003',
                'collections' => ['rings', 'gifts-under-800'],
            ],
            [
                'name' => 'Curb Chain Bracelet',
                'slug' => 'curb-chain-bracelet',
                'description' => 'Medium curb links with a secure lobster clasp.',
                'price' => 890,
                'compare' => 990,
                'sku' => 'SLV-BRC-001',
                'collections' => ['bracelets'],
            ],
            [
                'name' => 'Open Cuff Bracelet',
                'slug' => 'open-cuff-bracelet',
                'description' => 'A sculpted open cuff with brushed surfaces and polished edges.',
                'price' => 1350,
                'compare' => null,
                'sku' => 'SLV-BRC-002',
                'collections' => ['bracelets'],
            ],
            [
                'name' => 'Bead Station Bracelet',
                'slug' => 'bead-station-bracelet',
                'description' => 'A fine chain with spaced spherical beads for subtle movement.',
                'price' => 710,
                'compare' => 800,
                'sku' => 'SLV-BRC-003',
                'collections' => ['bracelets', 'gifts-under-800'],
            ],
            [
                'name' => 'Dome Stud Earrings',
                'slug' => 'dome-stud-earrings',
                'description' => 'Softly domed studs with a quiet high polish.',
                'price' => 480,
                'compare' => null,
                'sku' => 'SLV-EAR-001',
                'collections' => ['earrings', 'gifts-under-800'],
            ],
            [
                'name' => 'Medium Hoop Earrings',
                'slug' => 'medium-hoop-earrings',
                'description' => 'Lightweight tubular hoops with a secure hinge closure.',
                'price' => 860,
                'compare' => 950,
                'sku' => 'SLV-EAR-002',
                'collections' => ['earrings'],
            ],
            [
                'name' => 'Drop Leaf Earrings',
                'slug' => 'drop-leaf-earrings',
                'description' => 'Organic leaf drops suspended from a fine silver hook.',
                'price' => 990,
                'compare' => null,
                'sku' => 'SLV-EAR-003',
                'collections' => ['earrings'],
            ],
            [
                'name' => 'Figaro Anklet',
                'slug' => 'figaro-anklet',
                'description' => 'A classic figaro pattern sized for the ankle with an extender.',
                'price' => 650,
                'compare' => 740,
                'sku' => 'SLV-ANK-001',
                'collections' => ['anklets', 'gifts-under-800'],
            ],
            [
                'name' => 'Satellite Anklet',
                'slug' => 'satellite-anklet',
                'description' => 'Delicate stations of silver beads along a fine cable chain.',
                'price' => 590,
                'compare' => null,
                'sku' => 'SLV-ANK-002',
                'collections' => ['anklets', 'gifts-under-800'],
            ],
            [
                'name' => 'Layered Silver Set',
                'slug' => 'layered-silver-set',
                'description' => 'A curated trio: fine chain necklace, twisted ring, and dome studs.',
                'price' => 1680,
                'compare' => 1890,
                'sku' => 'SLV-SET-001',
                'collections' => ['necklaces', 'rings', 'earrings'],
            ],
        ];

        DB::transaction(function () use ($products, $collectionMap, $warehouse): void {
            foreach ($products as $index => $payload) {
                $product = Product::query()->updateOrCreate(
                    ['slug' => $payload['slug']],
                    [
                        'name' => $payload['name'],
                        'description' => $payload['description'],
                        'status' => ProductStatus::Active,
                        'meta_title' => $payload['name'].' | Lamzya',
                        'meta_description' => Str::limit($payload['description'], 150),
                        'published_at' => now()->subDays(count($products) - $index),
                    ],
                );

                $variant = ProductVariant::query()->updateOrCreate(
                    ['sku' => $payload['sku']],
                    [
                        'product_id' => $product->id,
                        'title' => 'Default',
                        'selling_price' => $payload['price'],
                        'compare_at_price' => $payload['compare'],
                        'cost_price' => round($payload['price'] * 0.45, 2),
                        'is_default' => true,
                        'status' => VariantStatus::Active,
                    ],
                );

                InventoryStock::query()->updateOrCreate(
                    [
                        'inventory_id' => $warehouse->id,
                        'variant_id' => $variant->id,
                    ],
                    [
                        'quantity' => 25,
                        'reserved_quantity' => 0,
                        'available_quantity' => 25,
                    ],
                );

                $sync = [];
                foreach ($payload['collections'] as $position => $slug) {
                    if (! isset($collectionMap[$slug])) {
                        continue;
                    }
                    $sync[$collectionMap[$slug]->id] = ['position' => $position];
                }

                $product->collections()->sync($sync);
            }
        });

        StorefrontCache::bump('catalog');
    }
}
