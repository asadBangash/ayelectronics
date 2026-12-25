<?php

namespace App\Services\Copilot;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class CopilotLlmClient
{
    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @return array<string, mixed>
     */
    public function chat(array $messages, array $tools = []): array
    {
        $apiKey = config('copilot.api_key');
        if (! $apiKey) {
            throw new RuntimeException('Copilot is not configured. Set OPENAI_API_KEY in your environment.');
        }

        $payload = [
            'model' => config('copilot.model'),
            'temperature' => config('copilot.temperature'),
            'messages' => $messages,
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        $response = Http::withToken($apiKey)
            ->timeout(120)
            ->post(rtrim(config('copilot.api_base'), '/').'/chat/completions', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('AI provider error: '.$response->body());
        }

        return $response->json();
    }
}