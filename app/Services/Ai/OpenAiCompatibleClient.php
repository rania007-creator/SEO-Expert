<?php

declare(strict_types=1);

namespace App\Services\Ai;

/** Chat-completions adapter: OpenAI and every provider that speaks the same API (set LLM_BASE_URL and LLM_MODEL). */
final class OpenAiCompatibleClient extends AbstractHttpLlmClient
{
    public function provider(): string
    {
        return 'openai';
    }

    protected function endpoint(): string
    {
        return $this->base('https://api.openai.com/v1').'/chat/completions';
    }

    protected function headers(string $key): array
    {
        return ['Authorization' => 'Bearer '.$key];
    }

    protected function payload(LlmRequest $request, string $model): array
    {
        $p = [
            'model' => $model, 'temperature' => $request->temperature, 'max_tokens' => $request->maxTokens,
            'messages' => [['role' => 'system', 'content' => $request->system], ['role' => 'user', 'content' => $request->user]],
        ];
        if ($request->json) {
            $p['response_format'] = ['type' => 'json_object'];
        }

        return $p;
    }

    protected function parse(array $body, string $model): LlmResponse
    {
        $text = $body['choices'][0]['message']['content'] ?? null;
        if (! is_string($text) || trim($text) === '') {
            throw new LlmException(LlmException::INVALID, 'The AI provider returned no text.');
        }

        return new LlmResponse($text, (int) ($body['usage']['prompt_tokens'] ?? 0), (int) ($body['usage']['completion_tokens'] ?? 0), (string) ($body['model'] ?? $model));
    }
}
