<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AiConversation;
use App\Models\AiSetting;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiAssistantTest extends TestCase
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
            'name' => 'AI Admin',
            'username' => 'ai_admin',
            'email' => 'ai_admin@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);

        $this->editor = User::query()->create([
            'name' => 'AI Editor',
            'username' => 'ai_editor',
            'email' => 'ai_editor@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Editor,
            'is_active' => true,
        ]);
    }

    public function test_administrator_can_update_ai_settings_without_exposing_full_key(): void
    {
        Sanctum::actingAs($this->admin);

        $response = $this->putJson('/api/ai/settings', [
            'api_key' => 'sk-test-secret-key-123456',
            'model' => 'gpt-4o-mini',
            'is_enabled' => true,
            'system_prompt' => 'Be helpful.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.has_api_key', true)
            ->assertJsonPath('data.is_enabled', true)
            ->assertJsonPath('data.model', 'gpt-4o-mini')
            ->assertJsonMissingPath('data.api_key');

        $masked = $response->json('data.api_key_masked');
        $this->assertIsString($masked);
        $this->assertStringNotContainsString('secret-key', $masked);
        $this->assertStringStartsWith('sk-', $masked);
        $this->assertStringEndsWith('3456', $masked);
        $this->assertLessThanOrEqual(24, strlen($masked));

        $blankKeyUpdate = $this->putJson('/api/ai/settings', [
            'api_key' => '',
            'model' => 'gpt-4o',
        ]);

        $blankKeyUpdate->assertOk()
            ->assertJsonPath('data.has_api_key', true)
            ->assertJsonPath('data.model', 'gpt-4o');

        $this->assertSame('sk-test-secret-key-123456', AiSetting::query()->find(1)?->api_key);
    }

    public function test_editor_cannot_manage_ai_settings(): void
    {
        Sanctum::actingAs($this->editor);

        $this->getJson('/api/ai/settings')->assertForbidden();
        $this->putJson('/api/ai/settings', ['is_enabled' => true])->assertForbidden();
        $this->postJson('/api/ai/settings/test')->assertForbidden();
    }

    public function test_staff_can_read_ai_status_without_secrets(): void
    {
        AiSetting::query()->findOrFail(1)->update([
            'api_key' => 'sk-test-secret-key-123456',
            'model' => 'gpt-4o-mini',
            'is_enabled' => true,
        ]);

        Sanctum::actingAs($this->editor);

        $this->getJson('/api/ai/status')
            ->assertOk()
            ->assertJsonPath('data.is_ready', true)
            ->assertJsonPath('data.model', 'gpt-4o-mini')
            ->assertJsonMissingPath('data.api_key')
            ->assertJsonMissingPath('data.api_key_masked');
    }

    public function test_staff_can_chat_when_ai_is_configured(): void
    {
        AiSetting::query()->findOrFail(1)->update([
            'api_key' => 'sk-test-secret-key-123456',
            'model' => 'gpt-4o-mini',
            'is_enabled' => true,
            'system_prompt' => 'Be brief.',
        ]);

        Http::fake([
            'api.openai.com/*' => Http::response([
                'id' => 'chatcmpl-test',
                'model' => 'gpt-4o-mini',
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Hello from OpenAI.',
                        ],
                    ],
                ],
                'usage' => ['total_tokens' => 12],
            ], 200),
        ]);

        Sanctum::actingAs($this->editor);

        $create = $this->postJson('/api/ai/conversations', []);
        $create->assertCreated();
        $conversationId = (int) $create->json('data.id');

        $send = $this->postJson("/api/ai/conversations/{$conversationId}/messages", [
            'content' => 'Hi assistant',
        ]);

        $send->assertOk()
            ->assertJsonPath('data.assistant_message.content', 'Hello from OpenAI.')
            ->assertJsonPath('data.user_message.content', 'Hi assistant');

        $this->assertDatabaseCount('ai_messages', 2);
        $this->assertDatabaseHas('ai_conversations', [
            'id' => $conversationId,
            'user_id' => $this->editor->id,
        ]);

        Http::assertSentCount(1);

        $today = now()->toDateString();
        Http::assertSent(function ($request) use ($today): bool {
            $body = $request->data();
            $system = data_get($body, 'messages.0.content');

            return is_string($system)
                && str_contains($system, "Today's date: {$today}")
                && str_contains($system, 'Current time (authoritative');
        });
    }

    public function test_staff_cannot_read_another_users_conversation(): void
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $this->admin->id,
            'title' => 'Admin thread',
        ]);

        Sanctum::actingAs($this->editor);

        $this->getJson("/api/ai/conversations/{$conversation->id}")->assertForbidden();
    }

    public function test_conversation_show_returns_latest_messages_page(): void
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $this->editor->id,
            'title' => 'Long thread',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $conversation->messages()->create([
                'role' => $i % 2 === 0 ? 'assistant' : 'user',
                'content' => "Message {$i}",
            ]);
        }

        Sanctum::actingAs($this->editor);

        $response = $this->getJson('/api/ai/conversations/'.$conversation->id.'?per_page=2')
            ->assertOk()
            ->assertJsonPath('meta.messages.has_more', true)
            ->assertJsonPath('meta.messages.per_page', 2);

        $messages = $response->json('data.messages');
        $this->assertCount(2, $messages);
        $this->assertSame('Message 4', $messages[0]['content']);
        $this->assertSame('Message 5', $messages[1]['content']);

        $older = $this->getJson('/api/ai/conversations/'.$conversation->id.'/messages?before_id='.$messages[0]['id'].'&per_page=2')
            ->assertOk()
            ->assertJsonPath('meta.has_more', true);

        $olderMessages = $older->json('data');
        $this->assertCount(2, $olderMessages);
        $this->assertSame('Message 2', $olderMessages[0]['content']);
        $this->assertSame('Message 3', $olderMessages[1]['content']);
    }

    public function test_staff_can_permanently_delete_own_conversation(): void
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $this->editor->id,
            'title' => 'Disposable thread',
        ]);

        $conversation->messages()->create([
            'role' => 'user',
            'content' => 'hello',
        ]);

        Sanctum::actingAs($this->editor);

        $this->deleteJson("/api/ai/conversations/{$conversation->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Conversation permanently deleted.');

        $this->assertDatabaseMissing('ai_conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('ai_messages', ['ai_conversation_id' => $conversation->id]);
    }

    public function test_staff_cannot_delete_another_users_conversation(): void
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $this->admin->id,
            'title' => 'Admin thread',
        ]);

        Sanctum::actingAs($this->editor);

        $this->deleteJson("/api/ai/conversations/{$conversation->id}")->assertForbidden();
        $this->assertDatabaseHas('ai_conversations', ['id' => $conversation->id]);
    }

    public function test_chat_can_use_live_order_tools(): void
    {
        $order = Order::factory()->create([
            'number' => 4242,
            'name' => '#4242',
            'total_price' => 250,
            'customer_snapshot' => [
                'display_name' => 'Nour Ali',
                'email' => 'nour@example.com',
                'phone' => '+201111111111',
            ],
        ]);

        AiSetting::query()->findOrFail(1)->update([
            'api_key' => 'sk-test-secret-key-123456',
            'model' => 'gpt-4o-mini',
            'is_enabled' => true,
            'system_prompt' => 'Use tools for live data.',
        ]);

        Http::fake([
            'api.openai.com/*' => Http::sequence()
                ->push([
                    'id' => 'chatcmpl-tools',
                    'model' => 'gpt-4o-mini',
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call_order_1',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'get_order',
                                    'arguments' => json_encode(['order_number' => 4242]),
                                ],
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'id' => 'chatcmpl-final',
                    'model' => 'gpt-4o-mini',
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => "Order #{$order->number} for Nour Ali totals 250.",
                        ],
                    ]],
                ], 200),
        ]);

        Sanctum::actingAs($this->editor);

        $conversationId = (int) $this->postJson('/api/ai/conversations', [])->json('data.id');

        $send = $this->postJson("/api/ai/conversations/{$conversationId}/messages", [
            'content' => 'What is the status of order 4242?',
        ]);

        $send->assertOk()
            ->assertJsonPath('data.tools_used.0', 'get_order')
            ->assertJsonPath('data.assistant_message.content', "Order #{$order->number} for Nour Ali totals 250.");

        Http::assertSentCount(2);
    }

    public function test_chat_can_use_analytics_overview_tool(): void
    {
        AiSetting::query()->findOrFail(1)->update([
            'api_key' => 'sk-test-secret-key-123456',
            'model' => 'gpt-4o-mini',
            'is_enabled' => true,
            'system_prompt' => 'Use tools for live data.',
        ]);

        Http::fake([
            'api.openai.com/*' => Http::sequence()
                ->push([
                    'id' => 'chatcmpl-analytics',
                    'model' => 'gpt-4o-mini',
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call_analytics_1',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'get_analytics_overview',
                                    'arguments' => json_encode([
                                        'start_date' => now()->subDays(6)->toDateString(),
                                        'end_date' => now()->toDateString(),
                                    ]),
                                ],
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'id' => 'chatcmpl-analytics-final',
                    'model' => 'gpt-4o-mini',
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Sessions and sales overview loaded from analytics.',
                        ],
                    ]],
                ], 200),
        ]);

        Sanctum::actingAs($this->editor);

        $conversationId = (int) $this->postJson('/api/ai/conversations', [])->json('data.id');

        $send = $this->postJson("/api/ai/conversations/{$conversationId}/messages", [
            'content' => 'How are sessions and sales looking this week?',
        ]);

        $send->assertOk()
            ->assertJsonPath('data.tools_used.0', 'get_analytics_overview')
            ->assertJsonPath('data.assistant_message.content', 'Sessions and sales overview loaded from analytics.');

        Http::assertSentCount(2);
    }
}
