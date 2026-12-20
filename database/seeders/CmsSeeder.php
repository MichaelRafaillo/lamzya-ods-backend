<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CmsPageStatus;
use App\Models\CmsBanner;
use App\Models\CmsPage;
use Illuminate\Database\Seeder;

class CmsSeeder extends Seeder
{
    public function run(): void
    {
        $pages = [
            [
                'slug' => 'about',
                'title' => 'About Lamzya',
                'body' => "Lamzya is a Cairo silver house. We design and finish 925 sterling jewelry in Khan el-Khalili, then fulfill from our 10th of Ramadan warehouse and Zamalek showroom.\n\nEvery piece is hallmarked, nickel-safe, and packed in a reusable linen pouch. We sell across Egypt with in-house delivery in Cairo and Bosta nationwide.",
                'meta_title' => 'About Lamzya Silver',
                'meta_description' => 'Cairo 925 sterling jewelry house — design, hallmark, and delivery across Egypt.',
            ],
            [
                'slug' => 'shipping',
                'title' => 'Shipping & delivery',
                'body' => "Cairo and Giza: in-house delivery, usually same day if confirmed before 14:00.\nGreater Cairo: Bosta, 1–2 days.\nRest of Egypt: Bosta, 2–6 days depending on governorate.\n\nFree shipping applies above the threshold shown at checkout. Cash, Visa, and Instapay on delivery are available for in-house runs; Bosta orders can be prepaid or COD.",
                'meta_title' => 'Shipping | Lamzya',
                'meta_description' => 'Delivery times and fees for Lamzya silver across Egypt.',
            ],
            [
                'slug' => 'silver-care',
                'title' => 'Caring for sterling silver',
                'body' => "925 silver naturally oxidises. Store pieces in the pouch, away from perfume and humidity.\nPolish with a silver cloth. Avoid chlorine and abrasive pastes.\nPearls should be put on last and wiped after wear.\nBring pieces to the Zamalek showroom for complimentary cleaning.",
                'meta_title' => 'Silver care | Lamzya',
                'meta_description' => 'How to keep Lamzya 925 sterling jewelry bright.',
            ],
            [
                'slug' => 'returns',
                'title' => 'Returns & exchanges',
                'body' => "Unworn pieces in original packaging may be exchanged within 14 days. Earrings cannot be returned for hygiene reasons unless faulty.\nCustom engraving is final sale.\nStart a return from your order confirmation or WhatsApp the CX team.",
                'meta_title' => 'Returns | Lamzya',
                'meta_description' => 'Lamzya return and exchange policy.',
            ],
            [
                'slug' => 'privacy',
                'title' => 'Privacy',
                'body' => "Lamzya stores account, order, and delivery data to fulfill purchases and prevent fraud. We do not sell customer lists. Analytics events are first-party. Contact privacy@lamzya-ods.test for access or deletion requests.",
                'meta_title' => 'Privacy | Lamzya',
                'meta_description' => 'How Lamzya handles customer data.',
            ],
        ];

        foreach ($pages as $page) {
            CmsPage::query()->updateOrCreate(
                ['slug' => $page['slug']],
                [
                    'title' => $page['title'],
                    'body' => $page['body'],
                    'meta_title' => $page['meta_title'],
                    'meta_description' => $page['meta_description'],
                    'status' => CmsPageStatus::Published,
                    'published_at' => now()->subDays(10),
                ],
            );
        }

        $banners = [
            [
                'title' => 'Quiet silver for Cairo light',
                'subtitle' => 'New herringbone and pearl — hallmarked 925.',
                'placement' => 'home_hero',
                'cta_label' => 'Shop necklaces',
                'cta_url' => '/collections/necklaces',
                'sort_order' => 1,
            ],
            [
                'title' => 'Rings, sized in-house',
                'subtitle' => '15% off the rings collection this fortnight.',
                'placement' => 'home_hero',
                'cta_label' => 'Shop rings',
                'cta_url' => '/collections/rings',
                'sort_order' => 2,
            ],
            [
                'title' => 'Gifts under EGP 800',
                'subtitle' => 'Studs, midi rings, and anklets ready to wrap.',
                'placement' => 'home_secondary',
                'cta_label' => 'Browse gifts',
                'cta_url' => '/collections/gifts-under-800',
                'sort_order' => 1,
            ],
        ];

        foreach ($banners as $banner) {
            CmsBanner::query()->updateOrCreate(
                ['title' => $banner['title'], 'placement' => $banner['placement']],
                array_merge($banner, [
                    'image_path' => 'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=1600&q=80',
                    'mobile_image_path' => 'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=800&q=80',
                    'is_active' => true,
                    'starts_at' => now()->subDays(3),
                    'ends_at' => now()->addMonths(2),
                ]),
            );
        }
    }
}
