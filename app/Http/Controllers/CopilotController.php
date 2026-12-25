<?php

namespace App\Http\Controllers;

use App\Models\CopilotConversation;
use App\Models\CopilotMessage;
use App\Services\Copilot\CopilotAgent;
use App\Services\Copilot\CopilotContextBuilder;
use App\Services\Copilot\CopilotPermissionGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CopilotController extends Controller
{
    public function __construct(
        protected CopilotPermissionGate $gate,
        protected CopilotContextBuilder $contextBuilder,
        protected CopilotAgent $agent
    ) {
        $this->middleware(function ($request, $next) {
            $user = Auth::guard('web')->user();
            if (! $this->gate->userCanAccessCopilot($user)) {
                return response()->json(['message' => 'Copilot is not available for this account.'], 403);
            }

            return $next($request);
        });
    }

    public function bootstrap(Request $request): JsonResponse
    {
        $user = Auth::guard('web')->user();
        $displayName = trim(($user->firstname ?? '').' '.($user->lastname ?? '')) ?: ($user->username ?? 'Admin');

        return response()->json([
            'enabled' => true,
            'user_name' => $displayName,
            'configured' => (bool) config('copilot.api_key'),
            'routes' => [
                'chat' => route('copilot.chat'),
                'conversations' => route('copilot.conversations'),
            ],
        ]);
    }

    public function conversations(): JsonResponse
    {
        $user = Auth::guard('web')->user();
        $items = CopilotConversation::query()
            ->where('user_id', $user->id)
            ->orderByDesc('updated_at')
            ->limit(30)
            ->get(['id', 'title', 'updated_at']);

        return response()->json(['conversations' => $items]);
    }

    public function storeConversation(Request $request): JsonResponse
    {
        $user = Auth::guard('web')->user();
        $page = $request->input('page_context');

        $conversation = CopilotConversation::create([
            'user_id' => $user->id,
            'title' => null,
            'page_context' => is_array($page) ? $page : null,
        ]);

        return response()->json(['conversation' => $conversation], 201);
    }

    public function messages(CopilotConversation $conversation): JsonResponse
    {
        $this->authorizeConversation($conversation);

        $messages = CopilotMessage::query()
            ->where('conversation_id', $conversation->id)
            ->whereIn('role', ['user', 'assistant'])
            ->orderBy('id')
            ->get(['id', 'role', 'content', 'created_at']);

        return response()->json(['messages' => $messages]);
    }

    public function destroyConversation(CopilotConversation $conversation): JsonResponse
    {
        $this->authorizeConversation($conversation);
        CopilotMessage::where('conversation_id', $conversation->id)->delete();
        $conversation->delete();

        return response()->json(['ok' => true]);
    }

    public function chat(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:4000',
            'conversation_id' => 'nullable|integer',
            'page_context' => 'nullable|array',
        ]);

        $user = Auth::guard('web')->user();
        $pageContext = $this->contextBuilder->build($user, $request, $request->input('page_context'));

        $conversationId = $request->input('conversation_id');
        if ($conversationId) {
            $conversation = CopilotConversation::where('user_id', $user->id)->findOrFail($conversationId);
        } else {
            $conversation = CopilotConversation::create([
                'user_id' => $user->id,
                'page_context' => $pageContext,
            ]);
        }

        try {
            $result = $this->agent->chat(
                $user,
                $conversation,
                $request->input('message'),
                $pageContext
            );
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'conversation_id' => $conversation->id,
                'reply' => config('copilot.api_key')
                    ? 'The assistant is temporarily unavailable. Please try again in a moment.'
                    : 'Copilot is not configured yet. Ask your administrator to set OPENAI_API_KEY in the server environment.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 200);
        }

        return response()->json($result);
    }

    protected function authorizeConversation(CopilotConversation $conversation): void
    {
        if ((int) $conversation->user_id !== (int) Auth::guard('web')->id()) {
            abort(403);
        }
    }
}