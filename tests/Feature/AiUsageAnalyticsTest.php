<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AiSetting;
use App\Models\AiUsageEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiUsageAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('ai.moderation.run_openai_moderation', false);
        Config::set('ai.moderation.classify_on_heuristic_flag', false);

        $this->admin = User::query()->create([
            'name' => 'Usage Admin',
            'username' => 'usage_admin',
            'email' => 'usage_admin@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);

        $this->editor = User::query()->create([
            'name' => 'Usage Editor',
            'username' => 'usage_editor',
            'email' => 'usage_editor@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Editor,
            'is_active' => true,
        ]);

        AiSetting::query()->findOrFail(1)->update([
            'api_key' => 'sk-test-secret-key-123456',
            'model' => 'gpt-4o-mini',
            'is_enabled' => true,
            'system_prompt' => 'Be brief.',
        ]);
    }

    public function test_chat_persists_usage_event(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response([
                'id' => 'chatcmpl-usage',
                'model' => 'gpt-4o-mini',
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Hello from OpenAI.',
                        ],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 20,
                    'completion_tokens' => 8,
                    'total_tokens' => 28,
                ],
            ], 200),
        ]);

        Sanctum::actingAs($this->editor);

        $conversation = $this->postJson('/api/ai/conversations', [])
            ->assertCreated()
            ->json('data.id');

        $this->postJson("/api/ai/conversations/{$conversation}/messages", [
            'content' => 'Hi Zyra',
        ])->assertOk();

        $this->assertDatabaseHas('ai_usage_events', [
            'user_id' => $this->editor->id,
            'ai_conversation_id' => $conversation,
            'source' => 'chat',
            'model' => 'gpt-4o-mini',
            'prompt_tokens' => 20,
            'completion_tokens' => 8,
            'total_tokens' => 28,
        ]);
    }

    public function test_administrator_can_view_usage_overview(): void
    {
        AiUsageEvent::query()->create([
            'user_id' => $this->editor->id,
            'ai_conversation_id' => null,
            'ai_message_id' => null,
            'source' => 'chat',
            'model' => 'gpt-4o-mini',
            'prompt_tokens' => 100,
            'completion_tokens' => 50,
            'total_tokens' => 150,
            'estimated_cost_usd' => 0.000045,
            'created_at' => now(),
        ]);

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/ai/usage')
            ->assertOk()
            ->assertJsonPath('data.summary.messages', 1)
            ->assertJsonPath('data.summary.total_tokens', 150)
            ->assertJsonPath('data.by_user.0.user_id', $this->editor->id)
            ->assertJsonPath('data.by_model.0.model', 'gpt-4o-mini')
            ->assertJsonPath('data.platform.available', false)
            ->assertJsonPath('data.platform.reason', 'admin_key_required')
            ->assertJsonStructure([
                'data' => [
                    'summary' => [
                        'messages',
                        'prompt_tokens',
                        'completion_tokens',
                        'total_tokens',
                        'estimated_cost_usd',
                        'unique_users',
                        'conversations',
                    ],
                    'daily',
                    'by_user',
                    'by_model',
                    'platform' => ['available', 'reason', 'message'],
                ],
                'meta' => ['start_date', 'end_date', 'timezone', 'pricing_note'],
            ]);
    }

    public function test_usage_overview_includes_openai_platform_when_admin_key_set(): void
    {
        Config::set('ai.openai_admin_api_key', 'sk-admin-test-key');

        $start = now()->subDay()->startOfDay()->timestamp;
        $mid = now()->startOfDay()->timestamp;
        $end = now()->addDay()->startOfDay()->timestamp;

        Http::fake([
            'api.openai.com/v1/organization/usage/completions*' => Http::response([
                'object' => 'page',
                'data' => [
                    [
                        'object' => 'bucket',
                        'start_time' => $mid,
                        'end_time' => $end,
                        'results' => [
                            [
                                'object' => 'organization.usage.completions.result',
                                'input_tokens' => 1000,
                                'output_tokens' => 500,
                                'num_model_requests' => 4,
                            ],
                        ],
                    ],
                ],
                'has_more' => false,
                'next_page' => null,
            ], 200),
            'api.openai.com/v1/organization/usage/moderations*' => Http::response([
                'object' => 'page',
                'data' => [
                    [
                        'object' => 'bucket',
                        'start_time' => $mid,
                        'end_time' => $end,
                        'results' => [
                            [
                                'object' => 'organization.usage.moderations.result',
                                'input_tokens' => 200,
                                'num_model_requests' => 2,
                            ],
                        ],
                    ],
                ],
                'has_more' => false,
                'next_page' => null,
            ], 200),
            'api.openai.com/v1/organization/costs*' => Http::response([
                'object' => 'page',
                'data' => [
                    [
                        'object' => 'bucket',
                        'start_time' => $mid,
                        'end_time' => $end,
                        'results' => [
                            [
                                'object' => 'organization.costs.result',
                                'amount' => ['value' => 0.0099, 'currency' => 'usd'],
                            ],
                        ],
                    ],
                ],
                'has_more' => false,
                'next_page' => null,
            ], 200),
        ]);

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/ai/usage?start_date='.now()->toDateString().'&end_date='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('data.platform.available', true)
            ->assertJsonPath('data.platform.summary.requests', 6)
            ->assertJsonPath('data.platform.summary.total_tokens', 1700)
            ->assertJsonPath('data.platform.summary.spend_usd', 0.0099);

        unset($start);
    }

    public function test_editor_cannot_view_usage_overview(): void
    {
        Sanctum::actingAs($this->editor);

        $this->getJson('/api/ai/usage')->assertForbidden();
    }
}
