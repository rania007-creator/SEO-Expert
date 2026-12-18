<?php

declare(strict_types=1);

namespace App\Services\Ai;

/** Anthropic Messages API adapter. There is no JSON mode: the prompt asks for JSON and ResponseValidator checks it. */
final class AnthropicClient extends AbstractHttpLlmClient
{
    public function provider(): string
    {
        return 'anthropic';
    }

    protected function endpoint(): string
    {
        return $this->base('https://api.anthropic.com').'/v1/messages';
    }

    protected function headers(string $key): array
    {
        return ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'];
    }

    protected function payload(LlmRequest $request, string $model): array
    {
        return [
            'model' => $model, 'max_tokens' => $request->maxTokens, 'temperature' => $request->temperature, 'system' => $request->system,
            'messages' => [['role' => 'user', 'content' => $request->user]],
        ];
    }

    protected function parse(array $body, string $model): LlmResponse
    {
        $text = '';
        foreach ((array) ($body['content'] ?? []) as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'text') {
                $text .= (string) ($block['text'] ?? '');
            }
        }
        if (trim($text) === '') {
            throw new LlmException(LlmException::INVALID, 'The AI provider returned no text (it may have refused the request).');
        }

        return new LlmResponse($text, (int) ($body['usage']['input_tokens'] ?? 0), (int) ($body['usage']['output_tokens'] ?? 0), (string) ($body['model'] ?? $model));
    }
}
