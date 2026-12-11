<?php

namespace Tests\Unit\Admin;

use App\Models\AuditLog;
use App\Services\Admin\SettingsRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SettingsRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private function repo(): SettingsRepository
    {
        return app(SettingsRepository::class);
    }

    public function test_registry_never_contains_forbidden_or_secret_keys(): void
    {
        $keys = array_keys($this->repo()->definitions());
        foreach (['crawler.respect_robots', 'crawler.allow_private_hosts', 'ai.api_key', 'mail.smtp_password'] as $forbidden) {
            $this->assertNotContains($forbidden, $keys);
        }
        foreach ($keys as $key) {
            $this->assertDoesNotMatchRegularExpression('/ssrf|risk|approval|audit|encrypt|secret|password|api_key|robots|private/i', $key);
        }
        foreach ($this->repo()->definitions() as $def) {
            $this->assertArrayNotHasKey('secret', $def);
        }
    }

    public function test_precedence_is_override_then_config_and_reset_restores_config(): void
    {
        config(['seo.crawler.max_pages' => 321]);
        $repo = new SettingsRepository(app(AuditLogger::class));
        $this->assertSame(321, $repo->get('crawler.max_pages'));

        $repo->set('crawler.max_pages', '800');
        $this->assertSame(800, $repo->get('crawler.max_pages'));
        $repo->applyToConfig();
        $this->assertSame(800, config('seo.crawler.max_pages'));

        $repo->reset('crawler.max_pages');
        $this->assertSame(321, $repo->get('crawler.max_pages'));
    }

    public function test_cache_is_invalidated_on_write(): void
    {
        $this->repo()->set('crawler.max_depth', 4);
        $this->assertSame(4, $this->repo()->get('crawler.max_depth'));
        $this->repo()->set('crawler.max_depth', 6);
        $this->assertSame(6, $this->repo()->get('crawler.max_depth'));
    }

    public function test_integer_boundaries(): void
    {
        foreach ([['crawler.max_pages', 10, 5000], ['crawler.max_depth', 1, 10], ['crawler.delay_ms', 100, 10000], ['alerts.grouping_window_minutes', 5, 1440], ['ai.daily_request_limit', 0, 100000]] as [$key, $min, $max]) {
            $this->repo()->set($key, (string) $min);
            $this->assertSame($min, $this->repo()->get($key));
            $this->repo()->set($key, (string) $max);
            $this->assertSame($max, $this->repo()->get($key));
            foreach ([(string) ($min - 1), (string) ($max + 1)] as $bad) {
                try {
                    $this->repo()->set($key, $bad);
                    $this->fail("$key accepted $bad");
                } catch (ValidationException $e) {
                    $this->assertStringContainsString("between $min and $max", $e->errors()[$key][0]);
                }
            }
        }
    }

    public function test_invalid_values_are_rejected(): void
    {
        foreach ([['crawler.max_pages', '1e3'], ['crawler.max_pages', '10.5'], ['crawler.max_pages', 'abc'], ['crawler.max_pages', ''], ['ai.driver', 'skynet'], ['mail.from_address', 'not-an-email'], ['ai.base_url', 'http://insecure.example'], ['ai.base_url', 'javascript:alert(1)'], ['alerts.email_enabled', 'maybe']] as [$key, $value]) {
            try {
                $this->repo()->set($key, $value);
                $this->fail("$key accepted [$value]");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertDatabaseCount('system_settings', 0);
    }

    public function test_valid_values_of_each_type_are_stored(): void
    {
        $this->repo()->set('ai.driver', 'anthropic');
        $this->repo()->set('mail.from_address', 'ops@example.com');
        $this->repo()->set('ai.base_url', 'https://api.example.com/v1');
        $this->repo()->set('alerts.email_enabled', '0');
        $this->repo()->set('mail.from_name', 'Ünïcode Sender ✓');

        $this->assertSame('anthropic', $this->repo()->get('ai.driver'));
        $this->assertFalse($this->repo()->get('alerts.email_enabled'));
        $this->assertSame('Ünïcode Sender ✓', $this->repo()->get('mail.from_name'));
    }

    public function test_unknown_key_is_refused_and_secrets_are_never_stored(): void
    {
        $this->expectException(ValidationException::class);
        try {
            $this->repo()->set('ai.api_key', 'sk-live-123456');
        } finally {
            $this->assertDatabaseCount('system_settings', 0);
        }
    }

    public function test_changes_and_resets_are_audited_with_old_and_new_values(): void
    {
        config(['seo.crawler.delay_ms' => 500]);
        $repo = new SettingsRepository(app(AuditLogger::class));
        $repo->set('crawler.delay_ms', 900);
        $repo->reset('crawler.delay_ms');

        $changed = AuditLog::where('event', 'system_setting.changed')->sole();
        $this->assertSame(500, $changed->old_values['value']);
        $this->assertSame(900, $changed->new_values['value']);
        $reset = AuditLog::where('event', 'system_setting.reset')->sole();
        $this->assertSame(900, $reset->old_values['value']);
        $this->assertSame(500, $reset->new_values['value']);
    }
}
