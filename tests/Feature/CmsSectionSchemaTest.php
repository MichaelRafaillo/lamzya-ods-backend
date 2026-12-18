<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CmsPageStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CmsSectionSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): User
    {
        $admin = User::query()->create([
            'name' => 'CMS Admin',
            'username' => 'cms_admin',
            'email' => 'cms_admin@lamzya-ods.test',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_store_rejects_unknown_section_type(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson('/api/v1/admin/cms-pages', [
            'title' => 'Home',
            'slug' => 'home',
            'status' => CmsPageStatus::Draft->value,
            'blocks' => [
                ['type' => 'not_a_real_section', 'settings' => []],
            ],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['blocks.0.type']);
    }

    public function test_store_normalizes_valid_sections(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson('/api/v1/admin/cms-pages', [
            'title' => 'Home',
            'slug' => 'home',
            'status' => CmsPageStatus::Published->value,
            'blocks' => [
                [
                    'type' => 'hero',
                    'settings' => [
                        'heading' => 'Lamzya Silver',
                        'subheading' => 'Quiet luxury for the everyday table.',
                        'cta_label' => 'Shop',
                        'cta_url' => '/products',
                    ],
                ],
                [
                    'type' => 'featured_products',
                    'settings' => [
                        'heading' => 'New arrivals',
                        'sort' => 'newest',
                        'limit' => 8,
                    ],
                ],
            ],
        ]);

        $response->assertCreated();
        $blocks = $response->json('data.blocks');
        $this->assertCount(2, $blocks);
        $this->assertSame('hero', $blocks[0]['type']);
        $this->assertNotEmpty($blocks[0]['id']);
        $this->assertSame('Lamzya Silver', $blocks[0]['settings']['heading']);
    }

    public function test_section_types_endpoint_lists_definitions(): void
    {
        $this->actingAsAdmin();

        $response = $this->getJson('/api/v1/admin/cms-section-types');

        $response->assertOk();
        $types = collect($response->json('data'))->pluck('type')->all();
        $this->assertContains('hero', $types);
        $this->assertContains('featured_products', $types);
        $this->assertContains('slideshow', $types);
        $this->assertContains('image_with_text', $types);
    }

    public function test_slideshow_accepts_nested_slide_blocks(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson('/api/v1/admin/cms-pages', [
            'title' => 'Gallery',
            'slug' => 'gallery',
            'status' => CmsPageStatus::Draft->value,
            'blocks' => [
                [
                    'type' => 'slideshow',
                    'settings' => [
                        'autoplay' => true,
                        'height' => 70,
                    ],
                    'blocks' => [
                        [
                            'type' => 'slide',
                            'settings' => [
                                'image_url' => '/storage/cms/sections/demo.jpg',
                                'heading' => 'Slide one',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertCreated();
        $this->assertSame('slideshow', $response->json('data.blocks.0.type'));
        $this->assertCount(1, $response->json('data.blocks.0.blocks'));
        $this->assertSame('Slide one', $response->json('data.blocks.0.blocks.0.settings.heading'));
    }

    public function test_store_persists_section_name_and_disabled(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson('/api/v1/admin/cms-pages', [
            'title' => 'Home',
            'slug' => 'home-flags',
            'status' => CmsPageStatus::Draft->value,
            'blocks' => [
                [
                    'type' => 'hero',
                    'name' => 'Homepage hero',
                    'disabled' => true,
                    'settings' => [
                        'heading' => 'Hidden for now',
                    ],
                ],
                [
                    'type' => 'cta',
                    'name' => '',
                    'disabled' => false,
                    'settings' => [
                        'heading' => 'Visible CTA',
                    ],
                ],
            ],
        ]);

        $response->assertCreated();
        $blocks = $response->json('data.blocks');
        $this->assertSame('Homepage hero', $blocks[0]['name']);
        $this->assertTrue($blocks[0]['disabled']);
        $this->assertNull($blocks[1]['name']);
        $this->assertFalse($blocks[1]['disabled']);
    }
}
