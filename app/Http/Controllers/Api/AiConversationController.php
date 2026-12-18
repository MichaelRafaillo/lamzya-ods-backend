<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\StoreAiConversationRequest;
use App\Http\Requests\Ai\StoreAiMessageRequest;
use App\Http\Resources\AiConversationResource;
use App\Http\Resources\AiMessageResource;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\Ai\AiChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiConversationController extends Controller
{
    public function __construct(
        private readonly AiChatService $chat,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AiConversation::class);

        /** @var User $user */
        $user = $request->user();
        $paginator = $this->chat->listForUser($user, $request->only(['per_page', 'page']));

        return response()->json([
            'data' => AiConversationResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreAiConversationRequest $request): JsonResponse
    {
        $this->authorize('create', AiConversation::class);

        /** @var User $user */
        $user = $request->user();
        $conversation = $this->chat->create($user, $request->validated('title'));

        return response()->json([
            'message' => 'Conversation created.',
            'data' => new AiConversationResource($conversation->load('messages')),
        ], 201);
    }

    public function show(Request $request, AiConversation $ai_conversation): JsonResponse
    {
        $this->authorize('view', $ai_conversation);

        $page = $this->chat->paginateMessages(
            $ai_conversation,
            null,
            (int) $request->integer('per_page', 40),
        );

        $ai_conversation->setRelation('messages', $page['messages']);

        return response()->json([
            'data' => new AiConversationResource($ai_conversation),
            'meta' => [
                'messages' => [
                    'has_more' => $page['has_more'],
                    'per_page' => $page['per_page'],
                ],
            ],
        ]);
    }

    public function messages(Request $request, AiConversation $ai_conversation): JsonResponse
    {
        $this->authorize('view', $ai_conversation);

        $beforeId = $request->filled('before_id') ? (int) $request->integer('before_id') : null;
        $page = $this->chat->paginateMessages(
            $ai_conversation,
            $beforeId,
            (int) $request->integer('per_page', 40),
        );

        return response()->json([
            'data' => AiMessageResource::collection($page['messages']),
            'meta' => [
                'has_more' => $page['has_more'],
                'per_page' => $page['per_page'],
                'before_id' => $beforeId,
            ],
        ]);
    }

    public function storeMessage(StoreAiMessageRequest $request, AiConversation $ai_conversation): JsonResponse
    {
        $this->authorize('sendMessage', $ai_conversation);

        /** @var User $user */
        $user = $request->user();
        $result = $this->chat->sendMessage($user, $ai_conversation, (string) $request->validated('content'));

        return response()->json([
            'message' => 'Message sent.',
            'data' => [
                'conversation' => new AiConversationResource($result['conversation']),
                'user_message' => new AiMessageResource($result['user_message']),
                'assistant_message' => new AiMessageResource($result['assistant_message']),
                'tools_used' => $result['tools_used'],
                'guardrails' => $result['guardrails'],
            ],
        ]);
    }

    public function destroy(Request $request, AiConversation $ai_conversation): JsonResponse
    {
        $this->authorize('delete', $ai_conversation);

        /** @var User $user */
        $user = $request->user();
        $this->chat->deleteForUser($user, $ai_conversation);

        return response()->json([
            'message' => 'Conversation permanently deleted.',
        ]);
    }
}
