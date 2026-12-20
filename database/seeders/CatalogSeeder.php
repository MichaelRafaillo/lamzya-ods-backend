<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CollectionRuleColumn;
use App\Enums\CollectionRuleOperator;
use App\Enums\CollectionStatus;
use App\Enums\CollectionType;
use App\Enums\ProductStatus;
use App\Enums\VariantStatus;
use App\Models\Collection;
use App\Models\CollectionRule;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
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
                'name' => 'Cairo Fulfillment Warehouse',
                'address' => 'Industrial Zone, 10th of Ramadan, Sharqia',
                'is_active' => true,
                'is_storefront' => true,
            ],
        );

        Inventory::query()->updateOrCreate(
            ['code' => 'ZML'],
            [
                'name' => 'Zamalek Showroom',
                'address' => '26 Brazil Street, Zamalek, Cairo',
                'is_active' => true,
                'is_storefront' => true,
            ],
        );

        Inventory::query()->updateOrCreate(
            ['code' => 'KHAN'],
            [
                'name' => 'Khan el-Khalili Workshop',
                'address' => 'El-Gamaleya, Khan el-Khalili, Cairo',
                'is_active' => true,
                'is_storefront' => false,
            ],
        );

        $collections = [
            ['name' => 'Necklaces', 'slug' => 'necklaces', 'subtitle' => 'Chains and pendants in quiet silver', 'description' => 'Layerable 925 sterling pieces for every neckline — from fine daily chains to statement pendants.', 'sort_order' => 10],
            ['name' => 'Rings', 'slug' => 'rings', 'subtitle' => 'Bands shaped for everyday wear', 'description' => 'Stackable and solitary 925 rings in polished and brushed silver finishes. Sized 14–18.', 'sort_order' => 20],
            ['name' => 'Bracelets', 'slug' => 'bracelets', 'subtitle' => 'Cuffs, chains, and soft links', 'description' => 'Wrist pieces with weight and movement — from slim chains to open cuffs.', 'sort_order' => 30],
            ['name' => 'Earrings', 'slug' => 'earrings', 'subtitle' => 'Studs, hoops, and drops', 'description' => 'Light silver earrings designed to catch soft light without overpowering the face.', 'sort_order' => 40],
            ['name' => 'Anklets', 'slug' => 'anklets', 'subtitle' => 'Delicate links for warm weather', 'description' => 'Fine anklets meant for bare feet, linen, and unhurried summer days.', 'sort_order' => 50],
            ['name' => 'Men\'s Silver', 'slug' => 'mens-silver', 'subtitle' => 'Heavier links and signets', 'description' => 'Sterling chains, bracelets, and signet rings cut with a quieter masculine line.', 'sort_order' => 55],
            ['name' => 'Sets & Gifting', 'slug' => 'sets-gifting', 'subtitle' => 'Ready-to-gift silver', 'description' => 'Curated Lamzya sets packed for birthdays, engagements, and Eid.', 'sort_order' => 58],
            ['name' => 'Gifts under 800', 'slug' => 'gifts-under-800', 'subtitle' => 'Thoughtful silver under EGP 800', 'description' => 'Accessible sterling pieces ready for birthdays, thank-yous, and quiet celebrations.', 'sort_order' => 60],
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

        $sale = Collection::query()->updateOrCreate(
            ['slug' => 'on-sale'],
            [
                'name' => 'On sale',
                'subtitle' => 'Sterling pieces with a compare-at price',
                'description' => 'Automated collection of active products currently discounted.',
                'sort_order' => 5,
                'status' => CollectionStatus::Active,
                'type' => CollectionType::Automated,
                'match' => 'all',
                'sort' => 'price_asc',
                'meta_title' => 'On sale | Lamzya Silver',
                'meta_description' => 'Discounted 925 sterling jewelry.',
            ],
        );
        CollectionRule::query()->updateOrCreate(
            ['collection_id' => $sale->id, 'column' => CollectionRuleColumn::CompareAtPrice, 'operator' => CollectionRuleOperator::GreaterThan],
            ['value' => '0', 'sort_order' => 0],
        );

        Collection::query()
            ->whereIn('slug', ['decoration', 'kitchen-tools'])
            ->update(['status' => CollectionStatus::Inactive]);

        $products = $this->products();

        DB::transaction(function () use ($products, $collectionMap, $warehouse): void {
            foreach ($products as $index => $payload) {
                $product = Product::query()->updateOrCreate(
                    ['slug' => $payload['slug']],
                    [
                        'name' => $payload['name'],
                        'description' => $payload['description'],
                        'brand' => 'Lamzya',
                        'status' => ProductStatus::from($payload['status'] ?? 'active'),
                        'meta_title' => $payload['name'].' | Lamzya',
                        'meta_description' => Str::limit($payload['description'], 150),
                        'published_at' => ($payload['status'] ?? 'active') === 'active'
                            ? now()->subDays(count($products) - $index)
                            : null,
                    ],
                );

                $this->syncVariants($product, $payload, $warehouse);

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

        $membership = app(\App\Services\Catalog\CollectionMembershipService::class);
        Collection::query()
            ->where('type', CollectionType::Automated)
            ->with('rules')
            ->get()
            ->each(fn (Collection $collection) => $membership->syncAutomated($collection));

        StorefrontCache::bump('catalog');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function products(): array
    {
        return [
            ['name' => 'Moonlight Pendant Necklace', 'slug' => 'moonlight-pendant-necklace', 'description' => 'A slim 925 cable chain with a softly brushed circular pendant. Hallmarked Lamzya, 45 cm with 5 cm extender.', 'price' => 950, 'compare' => 1100, 'sku' => 'SLV-NCK-001', 'weight' => 4.8, 'collections' => ['necklaces']],
            ['name' => 'Baroque Pearl Necklace', 'slug' => 'baroque-pearl-necklace', 'description' => 'Sterling links interrupted by irregular freshwater pearls. Each pearl is unique.', 'price' => 1450, 'compare' => null, 'sku' => 'SLV-NCK-002', 'weight' => 8.2, 'collections' => ['necklaces']],
            ['name' => 'Paperclip Chain Necklace', 'slug' => 'paperclip-chain-necklace', 'description' => 'Elongated 925 links with a mirror polish for everyday layering. 42 cm.', 'price' => 780, 'compare' => 890, 'sku' => 'SLV-NCK-003', 'weight' => 6.1, 'collections' => ['necklaces', 'gifts-under-800']],
            ['name' => 'Herringbone Collar', 'slug' => 'herringbone-collar', 'description' => 'A flat herringbone collar that sits close to the collarbone. 4 mm width.', 'price' => 1680, 'compare' => null, 'sku' => 'SLV-NCK-004', 'weight' => 12.4, 'collections' => ['necklaces']],
            ['name' => 'Figaro Chain 50cm', 'slug' => 'figaro-chain-50cm', 'description' => 'Classic Figaro links in polished sterling. Unisex length with lobster clasp.', 'price' => 1120, 'compare' => 1290, 'sku' => 'SLV-NCK-005', 'weight' => 14.0, 'collections' => ['necklaces', 'mens-silver']],
            ['name' => 'Evil Eye Pendant', 'slug' => 'evil-eye-pendant', 'description' => 'A petite nazar charm in blue enamel set in 925 silver. Protective and everyday.', 'price' => 690, 'compare' => null, 'sku' => 'SLV-NCK-006', 'weight' => 3.4, 'collections' => ['necklaces', 'gifts-under-800']],
            ['name' => 'Nameplate Necklace', 'slug' => 'nameplate-necklace', 'description' => 'A slim horizontal bar ready for engraving at the Zamalek showroom.', 'price' => 980, 'compare' => null, 'sku' => 'SLV-NCK-007', 'weight' => 5.0, 'collections' => ['necklaces']],
            ['name' => 'Tennis Necklace 3mm', 'slug' => 'tennis-necklace-3mm', 'description' => 'A continuous line of cubic zirconia set in sterling cups. Evening and bridal.', 'price' => 2890, 'compare' => 3200, 'sku' => 'SLV-NCK-008', 'weight' => 18.5, 'collections' => ['necklaces']],
            ['name' => 'Lariat Drop Necklace', 'slug' => 'lariat-drop-necklace', 'description' => 'An open lariat with a teardrop finial. Adjusts without a clasp.', 'price' => 840, 'compare' => null, 'sku' => 'SLV-NCK-009', 'weight' => 5.6, 'collections' => ['necklaces']],
            ['name' => 'Signet Ring', 'slug' => 'signet-ring', 'description' => 'A classic oval face with a satin finish and solid 925 band.', 'price' => 1200, 'compare' => null, 'sku' => 'SLV-RNG-001', 'weight' => 6.8, 'collections' => ['rings'], 'sizes' => [15, 16, 17, 18]],
            ['name' => 'Twisted Band Ring', 'slug' => 'twisted-band-ring', 'description' => 'Two strands of silver wound into a continuous stackable band.', 'price' => 620, 'compare' => 720, 'sku' => 'SLV-RNG-002', 'weight' => 2.9, 'collections' => ['rings', 'gifts-under-800'], 'sizes' => [14, 15, 16, 17]],
            ['name' => 'Open Wave Ring', 'slug' => 'open-wave-ring', 'description' => 'An open silhouette with a soft wave along the outer edge. Adjustable.', 'price' => 540, 'compare' => null, 'sku' => 'SLV-RNG-003', 'weight' => 2.4, 'collections' => ['rings', 'gifts-under-800']],
            ['name' => 'Eternity CZ Band', 'slug' => 'eternity-cz-band', 'description' => 'Full eternity band of round cubic zirconia in shared-prong sterling.', 'price' => 1580, 'compare' => 1750, 'sku' => 'SLV-RNG-004', 'weight' => 3.6, 'collections' => ['rings'], 'sizes' => [15, 16, 17]],
            ['name' => 'Solitaire Promise Ring', 'slug' => 'solitaire-promise-ring', 'description' => 'A 6 mm round CZ solitaire on a slim 925 shank. Quiet proposal alternative.', 'price' => 980, 'compare' => null, 'sku' => 'SLV-RNG-005', 'weight' => 3.1, 'collections' => ['rings'], 'sizes' => [15, 16, 17, 18]],
            ['name' => 'Midi Stack Ring', 'slug' => 'midi-stack-ring', 'description' => 'A thin midi ring meant to sit above the knuckle. Sold as a single.', 'price' => 320, 'compare' => null, 'sku' => 'SLV-RNG-006', 'weight' => 1.1, 'collections' => ['rings', 'gifts-under-800']],
            ['name' => 'Men\'s Brushed Signet', 'slug' => 'mens-brushed-signet', 'description' => 'Wider 925 signet with a brushed face. Sized for everyday wear.', 'price' => 1450, 'compare' => null, 'sku' => 'SLV-RNG-007', 'weight' => 9.4, 'collections' => ['rings', 'mens-silver'], 'sizes' => [18, 19, 20, 21]],
            ['name' => 'Curb Chain Bracelet', 'slug' => 'curb-chain-bracelet', 'description' => 'Medium curb links with a secure lobster clasp. 18 cm.', 'price' => 890, 'compare' => 990, 'sku' => 'SLV-BRC-001', 'weight' => 9.2, 'collections' => ['bracelets']],
            ['name' => 'Open Cuff Bracelet', 'slug' => 'open-cuff-bracelet', 'description' => 'A sculpted open cuff with brushed surfaces and polished edges.', 'price' => 1350, 'compare' => null, 'sku' => 'SLV-BRC-002', 'weight' => 16.0, 'collections' => ['bracelets']],
            ['name' => 'Bead Station Bracelet', 'slug' => 'bead-station-bracelet', 'description' => 'A fine chain with spaced spherical beads for subtle movement.', 'price' => 710, 'compare' => 800, 'sku' => 'SLV-BRC-003', 'weight' => 4.5, 'collections' => ['bracelets', 'gifts-under-800']],
            ['name' => 'Tennis Bracelet 2.5mm', 'slug' => 'tennis-bracelet-25mm', 'description' => 'Slim tennis bracelet with box clasp and safety latch.', 'price' => 2190, 'compare' => null, 'sku' => 'SLV-BRC-004', 'weight' => 11.8, 'collections' => ['bracelets']],
            ['name' => 'Herringbone Bracelet', 'slug' => 'herringbone-bracelet', 'description' => 'Flat herringbone links that catch light along the wrist. 17 cm.', 'price' => 1240, 'compare' => 1390, 'sku' => 'SLV-BRC-005', 'weight' => 8.7, 'collections' => ['bracelets']],
            ['name' => 'Men\'s Curb Bracelet', 'slug' => 'mens-curb-bracelet', 'description' => 'Heavier 6 mm curb bracelet with a box clasp. 20 cm.', 'price' => 1680, 'compare' => null, 'sku' => 'SLV-BRC-006', 'weight' => 22.0, 'collections' => ['bracelets', 'mens-silver']],
            ['name' => 'Charm Bracelet Base', 'slug' => 'charm-bracelet-base', 'description' => 'A 925 cable bracelet with jump rings ready for Lamzya charms.', 'price' => 760, 'compare' => null, 'sku' => 'SLV-BRC-007', 'weight' => 7.0, 'collections' => ['bracelets', 'gifts-under-800']],
            ['name' => 'Dome Stud Earrings', 'slug' => 'dome-stud-earrings', 'description' => 'Softly domed studs with a quiet high polish. Butterfly backs.', 'price' => 480, 'compare' => null, 'sku' => 'SLV-EAR-001', 'weight' => 1.8, 'collections' => ['earrings', 'gifts-under-800']],
            ['name' => 'Medium Hoop Earrings', 'slug' => 'medium-hoop-earrings', 'description' => 'Lightweight tubular hoops, 25 mm, with a secure hinge closure.', 'price' => 860, 'compare' => 950, 'sku' => 'SLV-EAR-002', 'weight' => 3.2, 'collections' => ['earrings']],
            ['name' => 'Drop Leaf Earrings', 'slug' => 'drop-leaf-earrings', 'description' => 'Organic leaf drops suspended from a fine silver hook.', 'price' => 990, 'compare' => null, 'sku' => 'SLV-EAR-003', 'weight' => 3.8, 'collections' => ['earrings']],
            ['name' => 'Huggie Hoops', 'slug' => 'huggie-hoops', 'description' => 'Tiny hinged huggies, 12 mm, for second piercings or daily wear.', 'price' => 520, 'compare' => 590, 'sku' => 'SLV-EAR-004', 'weight' => 1.6, 'collections' => ['earrings', 'gifts-under-800']],
            ['name' => 'Threader Chain Earrings', 'slug' => 'threader-chain-earrings', 'description' => 'Fine box-chain threaders that frame the jaw. 8 cm drop.', 'price' => 740, 'compare' => null, 'sku' => 'SLV-EAR-005', 'weight' => 2.2, 'collections' => ['earrings']],
            ['name' => 'Ear Cuff Pair', 'slug' => 'ear-cuff-pair', 'description' => 'A pair of no-pierce cuffs with a hammered finish.', 'price' => 610, 'compare' => null, 'sku' => 'SLV-EAR-006', 'weight' => 2.8, 'collections' => ['earrings', 'gifts-under-800']],
            ['name' => 'Pearl Drop Earrings', 'slug' => 'pearl-drop-earrings', 'description' => 'Freshwater pearls on sterling hooks. Bridal and evening.', 'price' => 1180, 'compare' => 1320, 'sku' => 'SLV-EAR-007', 'weight' => 3.5, 'collections' => ['earrings']],
            ['name' => 'Figaro Anklet', 'slug' => 'figaro-anklet', 'description' => 'A classic figaro pattern sized for the ankle with a 3 cm extender.', 'price' => 650, 'compare' => 740, 'sku' => 'SLV-ANK-001', 'weight' => 4.2, 'collections' => ['anklets', 'gifts-under-800']],
            ['name' => 'Satellite Anklet', 'slug' => 'satellite-anklet', 'description' => 'Delicate stations of silver beads along a fine cable chain.', 'price' => 590, 'compare' => null, 'sku' => 'SLV-ANK-002', 'weight' => 3.1, 'collections' => ['anklets', 'gifts-under-800']],
            ['name' => 'Layered Silver Set', 'slug' => 'layered-silver-set', 'description' => 'A curated trio: fine chain necklace, twisted ring, and dome studs. Gift boxed.', 'price' => 1680, 'compare' => 1890, 'sku' => 'SLV-SET-001', 'weight' => 12.0, 'collections' => ['necklaces', 'rings', 'earrings', 'sets-gifting']],
            ['name' => 'Bridal Pearl Set', 'slug' => 'bridal-pearl-set', 'description' => 'Baroque pearl necklace with matching pearl drops, packed in a Lamzya linen box.', 'price' => 2450, 'compare' => 2630, 'sku' => 'SLV-SET-002', 'weight' => 14.5, 'collections' => ['sets-gifting', 'necklaces', 'earrings']],
            ['name' => 'Everyday Hoop & Chain Set', 'slug' => 'everyday-hoop-chain-set', 'description' => 'Paperclip chain and medium hoops — the pair customers reorder.', 'price' => 1490, 'compare' => 1640, 'sku' => 'SLV-SET-003', 'weight' => 9.3, 'collections' => ['sets-gifting']],
            ['name' => 'Kids Mini Studs', 'slug' => 'kids-mini-studs', 'description' => 'Tiny 4 mm sterling studs with locking backs. Nickel-safe 925.', 'price' => 280, 'compare' => null, 'sku' => 'SLV-KID-001', 'weight' => 0.9, 'collections' => ['earrings', 'gifts-under-800']],
            ['name' => 'Men\'s Figaro Chain 55cm', 'slug' => 'mens-figaro-chain-55cm', 'description' => 'A heavier Figaro chain finished for daily wear. 55 cm.', 'price' => 1890, 'compare' => null, 'sku' => 'SLV-MEN-001', 'weight' => 24.0, 'collections' => ['mens-silver', 'necklaces']],
            ['name' => 'Atelier Sample Cuff', 'slug' => 'atelier-sample-cuff', 'description' => 'Workshop sample cuff — not for sale. Kept for photography and wholesale.', 'price' => 0, 'compare' => null, 'sku' => 'SLV-SMP-001', 'weight' => 15.0, 'collections' => ['bracelets'], 'status' => 'draft'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function syncVariants(Product $product, array $payload, Inventory $warehouse): void
    {
        $sizes = $payload['sizes'] ?? null;
        $status = ($payload['status'] ?? 'active') === 'active' ? VariantStatus::Active : VariantStatus::Inactive;

        if (is_array($sizes) && $sizes !== []) {
            $option = ProductOption::query()->updateOrCreate(
                ['product_id' => $product->id, 'name' => 'Size'],
                ['sort_order' => 0],
            );

            $keepSkus = [];
            foreach ($sizes as $i => $size) {
                $value = ProductOptionValue::query()->updateOrCreate(
                    ['product_option_id' => $option->id, 'value' => (string) $size],
                    ['sort_order' => $i],
                );
                $sku = $payload['sku'].'-'.$size;
                $keepSkus[] = $sku;
                $variant = ProductVariant::query()->updateOrCreate(
                    ['sku' => $sku],
                    [
                        'product_id' => $product->id,
                        'title' => 'Size '.$size,
                        'barcode' => $this->barcode($sku),
                        'selling_price' => $payload['price'],
                        'compare_at_price' => $payload['compare'],
                        'cost_price' => round(((float) $payload['price']) * 0.42, 2),
                        'weight' => $payload['weight'],
                        'is_default' => $i === 1,
                        'status' => $status,
                    ],
                );
                $variant->optionValues()->sync([$value->id]);
                $this->stock($warehouse, $variant, 8 + (($i + $product->id) % 18));
            }

            ProductVariant::query()
                ->where('product_id', $product->id)
                ->whereNotIn('sku', $keepSkus)
                ->delete();

            return;
        }

        $variant = ProductVariant::query()->updateOrCreate(
            ['sku' => $payload['sku']],
            [
                'product_id' => $product->id,
                'title' => 'Default',
                'barcode' => $this->barcode($payload['sku']),
                'selling_price' => $payload['price'],
                'compare_at_price' => $payload['compare'],
                'cost_price' => round(((float) $payload['price']) * 0.42, 2),
                'weight' => $payload['weight'],
                'is_default' => true,
                'status' => $status,
            ],
        );

        $qty = $status === VariantStatus::Active ? 12 + ($product->id % 28) : 2;
        $this->stock($warehouse, $variant, $qty);
    }

    private function stock(Inventory $warehouse, ProductVariant $variant, int $qty): void
    {
        InventoryStock::query()->updateOrCreate(
            [
                'inventory_id' => $warehouse->id,
                'variant_id' => $variant->id,
            ],
            [
                'quantity' => $qty,
                'reserved_quantity' => 0,
                'available_quantity' => $qty,
            ],
        );
    }

    private function barcode(string $sku): string
    {
        $digits = str_pad((string) abs(crc32($sku)), 10, '0', STR_PAD_LEFT);

        return '622'.$digits;
    }
}
