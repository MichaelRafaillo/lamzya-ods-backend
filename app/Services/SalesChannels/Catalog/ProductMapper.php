<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Catalog;

use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesChannelProductOverride;
use App\Support\MediaStorage;

final class ProductMapper
{
    /**
     * Map a Lamzya product+variant to Meta catalog item fields.
     *
     * @return array<string, mixed>
     */
    public function toMetaCatalogItem(
        Product $product,
        ?ProductVariant $variant = null,
        ?SalesChannelProductOverride $override = null,
    ): array {
        $variant = $variant ?? $product->variants->first();
        $currency = (string) config('sales_channels.currency', 'EGP');
        $storefrontUrl = rtrim((string) config('sales_channels.storefront_url'), '/');

        $title = $override?->title ?? $product->name;
        $description = $override?->description ?? $product->description ?? $title;
        $brand = $override?->brand ?? $product->brand ?? 'Generic';

        $imageUrl = $this->resolveImageUrl($product, $variant);
        $link = $storefrontUrl . '/products/' . $product->slug;

        $availability = $this->resolveAvailability($variant);

        $item = [
            'retailer_id' => $this->buildRetailerId($product, $variant),
            'name' => $title,
            'description' => $description,
            'brand' => $brand,
            'url' => $link,
            'availability' => $availability,
            'condition' => 'new',
            'currency' => $currency,
        ];

        if ($imageUrl) {
            $item['image_url'] = $imageUrl;
        }

        if ($variant) {
            $item['price'] = $this->formatPrice($variant->selling_price, $currency);

            if ($variant->compare_at_price && (float) $variant->compare_at_price > (float) $variant->selling_price) {
                $item['sale_price'] = $item['price'];
                $item['price'] = $this->formatPrice($variant->compare_at_price, $currency);
            }

            if (filled($variant->sku)) {
                $item['retailer_product_group_id'] = 'product-' . $product->id;
            }

            if (filled($variant->barcode)) {
                $item['gtin'] = $variant->barcode;
            }
        }

        return $item;
    }

    /**
     * Map a Lamzya product+variant to a Google Merchant Center product.
     *
     * @return array<string, mixed>
     */
    public function toGoogleMerchantProduct(
        Product $product,
        ?ProductVariant $variant = null,
        ?SalesChannelProductOverride $override = null,
    ): array {
        $variant = $variant ?? $product->variants->first();
        $currency = (string) config('sales_channels.currency', 'EGP');
        $storefrontUrl = rtrim((string) config('sales_channels.storefront_url'), '/');
        $language = (string) config('sales_channels.google.content_language', 'en');
        $country = (string) config('sales_channels.google.target_country', 'EG');
        $offerId = $this->buildRetailerId($product, $variant);

        $title = $override?->title ?? $product->name;
        $description = $override?->description ?? $product->description ?? $title;
        $brand = $override?->brand ?? $product->brand ?? 'Lamzya';
        $imageUrl = $this->resolveImageUrl($product, $variant);

        $item = [
            'id' => 'online:' . $language . ':' . $country . ':' . $offerId,
            'offerId' => $offerId,
            'title' => $title,
            'description' => $description,
            'link' => $storefrontUrl . '/products/' . $product->slug,
            'contentLanguage' => $language,
            'targetCountry' => $country,
            'channel' => 'online',
            'availability' => $this->resolveAvailability($variant),
            'condition' => 'new',
            'brand' => $brand,
            'itemGroupId' => 'product-' . $product->id,
        ];

        if ($imageUrl) {
            $item['imageLink'] = $imageUrl;
        }

        if ($variant) {
            $price = number_format((float) $variant->selling_price, 2, '.', '');
            $item['price'] = [
                'value' => $price,
                'currency' => $currency,
            ];

            if ($variant->compare_at_price && (float) $variant->compare_at_price > (float) $variant->selling_price) {
                $item['salePrice'] = $item['price'];
                $item['price'] = [
                    'value' => number_format((float) $variant->compare_at_price, 2, '.', ''),
                    'currency' => $currency,
                ];
            }

            if (filled($variant->barcode)) {
                $item['gtin'] = $variant->barcode;
            }
        }

        return $item;
    }

    /**
     * Map a Lamzya product+variant to a TikTok ecommerce catalog product.
     *
     * @return array<string, mixed>
     */
    public function toTikTokCatalogProduct(
        Product $product,
        ?ProductVariant $variant = null,
        ?SalesChannelProductOverride $override = null,
    ): array {
        $variant = $variant ?? $product->variants->first();
        $currency = (string) config('sales_channels.currency', 'EGP');
        $storefrontUrl = rtrim((string) config('sales_channels.storefront_url'), '/');

        $title = $override?->title ?? $product->name;
        $description = $override?->description ?? $product->description ?? $title;
        $brand = $override?->brand ?? $product->brand ?? 'Lamzya';
        $imageUrl = $this->resolveImageUrl($product, $variant);
        $inStock = $this->resolveAvailability($variant) === 'in stock';

        $item = [
            'sku_id' => mb_substr($this->buildRetailerId($product, $variant), 0, 100),
            'title' => mb_substr((string) $title, 0, 500),
            'description' => mb_substr((string) $description, 0, 10000),
            'availability' => $inStock ? 'IN_STOCK' : 'OUT_OF_STOCK',
            'brand' => mb_substr((string) $brand, 0, 150),
            'item_group_id' => 'product-' . $product->id,
            'product_detail' => [
                'condition' => 'NEW',
            ],
            'landing_page' => [
                'landing_page_url' => $storefrontUrl . '/products/' . $product->slug,
            ],
        ];

        if ($imageUrl) {
            $item['image_url'] = $imageUrl;
        }

        if ($variant) {
            $price = (float) $variant->selling_price;
            $priceInfo = [
                'price' => $price,
                'currency' => $currency,
            ];

            if ($variant->compare_at_price && (float) $variant->compare_at_price > $price) {
                $priceInfo['sale_price'] = $price;
                $priceInfo['price'] = (float) $variant->compare_at_price;
            }

            $item['price_info'] = $priceInfo;

            if (filled($variant->barcode)) {
                $item['global_trade_item_number'] = $variant->barcode;
            }
        } else {
            $item['price_info'] = [
                'price' => 0,
                'currency' => $currency,
            ];
        }

        return $item;
    }

    private function buildRetailerId(Product $product, ?ProductVariant $variant): string
    {
        if ($variant && filled($variant->sku)) {
            return $variant->sku;
        }

        return 'product-' . $product->id . ($variant ? '-variant-' . $variant->id : '');
    }

    private function resolveImageUrl(Product $product, ?ProductVariant $variant): ?string
    {
        // Variant image first
        if ($variant) {
            $variant->loadMissing('images');
            $variantImage = $variant->images->first();
            if ($variantImage && filled($variantImage->path ?? $variantImage->url ?? null)) {
                return MediaStorage::url($variantImage->path ?? $variantImage->url);
            }
        }

        // Product image fallback
        $product->loadMissing('images');
        $productImage = $product->images->first();
        if ($productImage && filled($productImage->path ?? null)) {
            return MediaStorage::url($productImage->path);
        }

        return null;
    }

    private function resolveAvailability(?ProductVariant $variant): string
    {
        if (! $variant) {
            return 'out of stock';
        }

        $totalAvailable = (int) InventoryStock::query()
            ->where('variant_id', $variant->id)
            ->sum('available_quantity');

        return $totalAvailable > 0 ? 'in stock' : 'out of stock';
    }

    private function formatPrice(mixed $amount, string $currency): string
    {
        $cents = (int) round((float) $amount * 100);

        return $cents . ' ' . $currency;
    }
}
