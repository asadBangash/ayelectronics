<?php

namespace App\Services\Copilot;

use App\Models\CopilotConversation;
use App\Models\CopilotMessage;
use App\Models\User;
use Illuminate\Support\Str;

class CopilotAgent
{
    public function __construct(
        protected CopilotLlmClient $llm,
        protected CopilotToolRunner $tools,
        protected CopilotKnowledgeService $knowledge,
        protected CopilotContextBuilder $contextBuilder
    ) {}

    /**
     * @param  array<string, mixed>  $pageContext
     * @return array{conversation_id: int, reply: string, tools_used: list<string>}
     */
    public function chat(User $user, CopilotConversation $conversation, string $userMessage, array $pageContext): array
    {
        $rag = $this->knowledge->search($userMessage, $pageContext, 4);
        $ragBlock = collect($rag)->map(fn ($h) => "[{$h['source']}]\n{$h['excerpt']}")->implode("\n\n---\n\n");

        $system = $this->systemPrompt($pageContext, $ragBlock);

        CopilotMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $userMessage,
            'metadata' => ['page_context' => $pageContext],
        ]);

        if (! $conversation->title) {
            $conversation->title = Str::limit($userMessage, 60);
            $conversation->save();
        }

        $history = $this->conversationMessagesForLlm($conversation->id);
        $messages = array_merge(
            [['role' => 'system', 'content' => $system]],
            $history
        );

        $toolsUsed = [];
        $maxRounds = config('copilot.max_tool_rounds', 6);

        for ($round = 0; $round < $maxRounds; $round++) {
            $response = $this->llm->chat($messages, $this->tools->definitions());
            $choice = $response['choices'][0]['message'] ?? null;
            if (! $choice) {
                break;
            }

            $toolCalls = $choice['tool_calls'] ?? null;
            if ($toolCalls) {
                $messages[] = [
                    'role' => 'assistant',
                    'content' => $choice['content'] ?? null,
                    'tool_calls' => $toolCalls,
                ];

                foreach ($toolCalls as $toolCall) {
                    $fn = $toolCall['function']['name'] ?? '';
                    $args = json_decode($toolCall['function']['arguments'] ?? '{}', true) ?: [];
                    $result = $this->tools->run($user, $fn, $args, $pageContext);
                    $toolsUsed[] = $fn;

                    CopilotMessage::create([
                        'conversation_id' => $conversation->id,
                        'role' => 'tool',
                        'content' => json_encode($result),
                        'metadata' => ['tool' => $fn],
                    ]);

                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $toolCall['id'],
                        'content' => json_encode($result),
                    ];
                }

                continue;
            }

            $reply = trim((string) ($choice['content'] ?? ''));
            if ($reply === '') {
                $reply = 'I could not generate a response. Please try again or rephrase your question.';
            }

            CopilotMessage::create([
                'conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => $reply,
                'metadata' => ['tools_used' => $toolsUsed],
            ]);

            $conversation->touch();

            return [
                'conversation_id' => $conversation->id,
                'reply' => $reply,
                'tools_used' => $toolsUsed,
            ];
        }

        $fallback = 'I hit the investigation limit for this question. Please ask a more specific question or try again.';
        CopilotMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $fallback,
        ]);

        return [
            'conversation_id' => $conversation->id,
            'reply' => $fallback,
            'tools_used' => $toolsUsed,
        ];
    }

    /**
     * @param  array<string, mixed>  $pageContext
     */
    protected function systemPrompt(array $pageContext, string $ragBlock): string
    {
        $pageJson = json_encode($pageContext, JSON_PRETTY_PRINT);

        return <<<PROMPT
You are the AY Electronics Admin Copilot—a patient technical support engineer for this Laravel POS/inventory admin panel.

Rules:
- READ-ONLY: never claim you changed data; guide the user to UI steps. Future write actions require confirmation.
- Use tools to verify facts about stock, sales, and documentation. Do not invent menus, fields, or database values.
- If tools or docs cannot verify something, say so clearly.
- Respect the user's permissions; if a tool returns an error, explain they need access from an administrator.
- Write in simple steps. Mention exact menu paths (e.g. Products → Create product → Initial Stock).
- The user may be on a specific page; use page_context when relevant.

page_context:
{$pageJson}

Retrieved knowledge (may be incomplete):
{$ragBlock}
PROMPT;
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    protected function conversationMessagesForLlm(int $conversationId): array
    {
        $rows = CopilotMessage::query()
            ->where('conversation_id', $conversationId)
            ->whereIn('role', ['user', 'assistant'])
            ->orderBy('id')
            ->get();

        $max = config('copilot.max_messages_per_conversation', 80);
        if ($rows->count() > $max) {
            $rows = $rows->slice(-$max);
        }

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'role' => $row->role === 'assistant' ? 'assistant' : 'user',
                'content' => (string) $row->content,
            ];
        }

        return $out;
    }
}