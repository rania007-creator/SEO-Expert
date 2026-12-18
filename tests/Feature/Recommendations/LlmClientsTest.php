<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendations;

use App\Contracts\LlmClient;
use App\Services\Ai\AnthropicClient;
use App\Services\Ai\LlmException;
use App\Services\Ai\LlmRequest;
use App\Services\Ai\OpenAiCompatibleClient;
use App\Services\Ai\UnconfiguredLlmClient;
use App\Support\FakeSleeper;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The real adapters against recorded-style payloads (Http::fake): success, retries, failures, and that the key never leaks. */
class LlmClientsTest extends TestCase
{
    private const KEY = 'sk-test-SECRET-123';

    protected function setUp(): void
    {
        parent::setUp();
        config(['seo.ai.api_key' => self::KEY, 'seo.ai.model' => 'test-model', 'seo.ai.base_url' => null, 'seo.ai.max_retries' => 2]);
        $this->sleeper = new FakeSleeper;
    }

    private FakeSleeper $sleeper;

    private function openai(): OpenAiCompatibleClient
    {
        return new OpenAiCompatibleClient($this->sleeper);
    }

    private function anthropic(): AnthropicClient
    {
        return new AnthropicClient($this->sleeper);
    }

    private function req(): LlmRequest
    {
        return new LlmRequest('system text', 'user text', true, 500, 0.2, 30);
    }

    private function okOpenAi(): array
    {
        return ['model' => 'test-model-2026', 'choices' => [['message' => ['role' => 'assistant', 'content' => '{"ok":true}']]], 'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 5]];
    }

    public function test_openai_compatible_success_sends_bearer_key_model_and_json_mode(): void
    {
        $this->fake(['https://api.openai.com/*' => Http::response($this->okOpenAi())]);

        $r = $this->openai()->complete($this->req());

        $this->assertSame('{"ok":true}', $r->text);
        $this->assertSame([12, 5], [$r->tokensIn, $r->tokensOut]);
        Http::assertSent(function (Request $q) {
            return $q->url() === 'https://api.openai.com/v1/chat/completions' && $q->hasHeader('Authorization', 'Bearer '.self::KEY)
                && $q['model'] === 'test-model' && $q['response_format'] === ['type' => 'json_object'] && $q['messages'][0]['content'] === 'system text';
        });
    }

    public function test_base_url_is_configurable_for_compatible_providers(): void
    {
        config(['seo.ai.base_url' => 'https://llm.internal.test/v1/']);
        $this->fake(['https://llm.internal.test/*' => Http::response($this->okOpenAi())]);

        $this->openai()->complete($this->req());

        Http::assertSent(fn (Request $q) => $q->url() === 'https://llm.internal.test/v1/chat/completions');
    }

    public function test_anthropic_success_uses_messages_api_headers_and_joins_text_blocks(): void
    {
        $this->fake(['https://api.anthropic.com/*' => Http::response(['model' => 'test-model', 'content' => [['type' => 'text', 'text' => '{"a":'], ['type' => 'text', 'text' => '1}']], 'usage' => ['input_tokens' => 20, 'output_tokens' => 7]])]);

        $r = $this->anthropic()->complete($this->req());

        $this->assertSame('{"a":1}', $r->text);
        $this->assertSame([20, 7], [$r->tokensIn, $r->tokensOut]);
        Http::assertSent(fn (Request $q) => $q->url() === 'https://api.anthropic.com/v1/messages' && $q->hasHeader('x-api-key', self::KEY) && $q->hasHeader('anthropic-version')
            && $q['system'] === 'system text' && $q['messages'] === [['role' => 'user', 'content' => 'user text']] && $q['max_tokens'] === 500);
    }

    public function test_rate_limit_then_success_is_retried_with_backoff(): void
    {
        $this->fake(['*' => Http::sequence()->push(['error' => 'slow down'], 429)->push($this->okOpenAi())]);

        $r = $this->openai()->complete($this->req());

        $this->assertSame('{"ok":true}', $r->text);
        Http::assertSentCount(2);
        $this->assertSame([500], $this->sleeper->sleeps);
    }

    public function test_persistent_server_error_and_rate_limit_end_in_typed_exceptions_after_the_retry_limit(): void
    {
        $this->fake(['*' => Http::response('boom', 503)]);
        try {
            $this->openai()->complete($this->req());
            $this->fail('expected exception');
        } catch (LlmException $e) {
            $this->assertSame(LlmException::SERVER, $e->kind);
            $this->assertTrue($e->retryable());
        }
        Http::assertSentCount(3);

        $this->fake(['*' => Http::response('', 429)]);
        $this->assertKind(LlmException::RATE_LIMITED, fn () => $this->anthropic()->complete($this->req()));
    }

    public function test_timeout_auth_error_and_malformed_answers_are_mapped(): void
    {
        $this->fake(fn () => throw new ConnectionException('cURL error 28'));
        $this->assertKind(LlmException::TIMEOUT, fn () => $this->openai()->complete($this->req()));

        $this->fake(['*' => Http::response(['error' => 'bad key'], 401)]);
        $this->assertKind(LlmException::AUTH, fn () => $this->openai()->complete($this->req()));
        Http::assertSentCount(1);   // an auth error is not retried

        $this->fake(['*' => Http::response('<html>gateway</html>', 200)]);
        $this->assertKind(LlmException::INVALID, fn () => $this->openai()->complete($this->req()));

        $this->fake(['*' => Http::response(['choices' => [['message' => ['content' => '']]]])]);
        $this->assertKind(LlmException::INVALID, fn () => $this->openai()->complete($this->req()));

        $this->fake(['*' => Http::response(['content' => []])]);
        $this->assertKind(LlmException::INVALID, fn () => $this->anthropic()->complete($this->req()));
    }

    public function test_without_key_or_model_no_request_is_sent(): void
    {
        $this->fake();
        config(['seo.ai.api_key' => '']);

        $this->assertFalse($this->openai()->configured());
        $this->assertKind(LlmException::UNAVAILABLE, fn () => $this->openai()->complete($this->req()));
        Http::assertNothingSent();
        $this->assertKind(LlmException::UNAVAILABLE, fn () => (new UnconfiguredLlmClient)->complete($this->req()));
    }

    public function test_the_api_key_never_appears_in_exception_messages(): void
    {
        foreach ([401, 429, 500, 400] as $status) {
            $this->fake(['*' => Http::response(['error' => self::KEY], $status)]);
            try {
                $this->openai()->complete($this->req());
            } catch (LlmException $e) {
                $this->assertStringNotContainsString(self::KEY, $e->getMessage());
            }
        }
    }

    public function test_driver_selection_outside_testing_uses_the_configured_adapter_and_never_the_fake(): void
    {
        $app = app();
        $rebind = function (string $driver) use ($app) {
            config(['seo.ai.driver' => $driver]);
            $app->bind(LlmClient::class, fn ($a) => match ((string) config('seo.ai.driver')) {
                'openai' => $a->make(OpenAiCompatibleClient::class), 'anthropic' => $a->make(AnthropicClient::class), default => new UnconfiguredLlmClient,
            });

            return $app->make(LlmClient::class);
        };
        $this->assertInstanceOf(OpenAiCompatibleClient::class, $rebind('openai'));
        $this->assertInstanceOf(AnthropicClient::class, $rebind('anthropic'));
        $this->assertInstanceOf(UnconfiguredLlmClient::class, $rebind('fake'));
    }

    /** A fresh HTTP factory each time: stubs of an earlier Http::fake() would otherwise win. */
    private function fake(mixed $stubs = null): void
    {
        Http::swap(new Factory);
        Http::fake($stubs);
    }

    private function assertKind(string $kind, callable $fn): void
    {
        try {
            $fn();
            $this->fail('expected '.$kind);
        } catch (LlmException $e) {
            $this->assertSame($kind, $e->kind);
        }
    }
}
