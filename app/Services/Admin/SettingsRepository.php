<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Whitelisted platform settings (FR-48). Resolution order: system_settings override -> .env/config -> registry default.
 * Overrides are copied into the config repository when a request, a command or a queued job STARTS, so a change is
 * active for new jobs and never alters a job that is already running.
 */
class SettingsRepository
{
    /** @var array<string, mixed> configuration values as they were before any override was applied */
    private array $originals = [];

    public function __construct(private AuditLogger $audit)
    {
        foreach ($this->definitions() as $key => $def) {
            $this->originals[$key] = config($def['config']);
        }
    }

    /** @return array<string, array<string, mixed>> */
    public function definitions(): array
    {
        return (array) config('seo.admin_settings', []);
    }

    /** @return array<string, mixed>|null */
    public function definition(string $key): ?array
    {
        return $this->definitions()[$key] ?? null;
    }

    /** @var array<string, string>|null overrides loaded for this request/job; reloaded by applyToConfig() */
    private ?array $memo = null;

    /** @return array<string, string> key => stored raw value; empty when the table is not available yet */
    public function overrides(): array
    {
        return $this->memo ??= $this->load();
    }

    /** @return array<string, string> */
    private function load(): array
    {
        try {
            return SystemSetting::query()->pluck('value', 'key')->all();
        } catch (Throwable) {
            return [];
        }
    }

    public function isOverridden(string $key): bool
    {
        return array_key_exists($key, $this->overrides());
    }

    public function get(string $key): mixed
    {
        $def = $this->definition($key) ?? throw new \InvalidArgumentException("Unknown setting [$key].");
        $overrides = $this->overrides();
        if (array_key_exists($key, $overrides)) {
            return $this->cast($def, $overrides[$key]);
        }

        return $this->default($key);
    }

    /** The value without any database override (what "reset to default" returns to). */
    public function default(string $key): mixed
    {
        $def = $this->definition($key) ?? throw new \InvalidArgumentException("Unknown setting [$key].");
        $original = $this->original($key);

        return $original ?? ($def['default'] ?? null);
    }

    /**
     * Validates and stores an override. Only whitelisted keys are accepted; secrets are never stored.
     *
     * @throws ValidationException
     */
    public function set(string $key, mixed $raw, ?User $actor = null): void
    {
        $def = $this->definition($key);
        if ($def === null) {
            throw ValidationException::withMessages([$key => 'This setting cannot be changed here.']);
        }

        $value = $this->validate($key, $def, $raw);
        $old = $this->isOverridden($key) ? $this->get($key) : null;
        $stored = is_bool($value) ? ($value ? '1' : '0') : (string) $value;

        SystemSetting::query()->updateOrCreate(['key' => $key], ['value' => $stored, 'is_secret' => false, 'updated_by' => $actor?->id]);
        $this->memo = null;

        $this->audit->log('system_setting.changed', null, ['key' => $key, 'value' => $old ?? $this->default($key)], ['key' => $key, 'value' => $value], actor: $actor);
    }

    public function reset(string $key, ?User $actor = null): void
    {
        $this->definition($key) ?? throw ValidationException::withMessages([$key => 'This setting cannot be changed here.']);

        $row = SystemSetting::query()->where('key', $key)->first();
        if ($row === null) {
            return;
        }
        $old = $this->get($key);
        $row->delete();
        $this->memo = null;

        $this->audit->log('system_setting.reset', null, ['key' => $key, 'value' => $old], ['key' => $key, 'value' => $this->default($key)], actor: $actor);
    }

    /** Copies every override into the config repository (called when a request, command or job starts). */
    public function applyToConfig(): void
    {
        $this->memo = $this->load(); // always fresh: one cheap query per request, command or job start

        foreach ($this->overrides() as $key => $raw) {
            $def = $this->definition($key);
            if ($def === null) {
                continue; // a key removed from the registry is ignored
            }
            config([$def['config'] => $this->cast($def, $raw)]);
        }
    }

    /** @param  array<string, mixed>  $def */
    public function validate(string $key, array $def, mixed $raw): mixed
    {
        $type = (string) $def['type'];
        $rules = match ($type) {
            'int' => ['required', 'integer', 'min:'.$def['min'], 'max:'.$def['max']],
            'bool' => ['required', 'boolean'],
            'enum' => ['required', 'in:'.implode(',', $def['options'])],
            'email' => ['required', 'email:rfc', 'max:190'],
            'https_url' => ['required', 'url:https', 'max:255', 'regex:/^https:\/\//i'],
            default => ['required', 'string', 'max:'.($def['max_length'] ?? 255)],
        };
        $input = is_string($raw) ? trim($raw) : $raw;
        if ($type === 'int' && is_string($input) && ! preg_match('/^\d+$/', $input)) {
            $input = 'x'; // digits only: "1e3", "10.5", "-5" and " 5 5" are rejected with the range message
        }

        $messages = [];
        if ($type === 'int') {
            foreach (['integer', 'min', 'max'] as $rule) {
                $messages["$key.$rule"] = "Enter a whole number between {$def['min']} and {$def['max']}.";
            }
        }
        if ($type === 'enum') {
            $messages["$key.in"] = 'Choose one of: '.implode(', ', $def['options']).'.';
        }
        if ($type === 'https_url') {
            $messages["$key.url"] = $messages["$key.regex"] = 'Enter a valid https:// URL.';
        }

        // Validated under the neutral name "value": a dotted key would be read as a nested path.
        $messages = collect($messages)->mapWithKeys(fn ($m, $k) => [preg_replace('/^'.preg_quote($key, '/').'/', 'value', $k) => $m])->all();
        try {
            $validated = Validator::make(['value' => $input], ['value' => $rules], $messages)->validate();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages([$key => $e->errors()['value']]);
        }

        return $this->cast($def, $validated['value']);
    }

    /** @param  array<string, mixed>  $def */
    private function cast(array $def, mixed $raw): mixed
    {
        return match ($def['type']) {
            'int' => (int) $raw,
            'bool' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            default => (string) $raw,
        };
    }

    /** The configuration value as it is without overrides. */
    private function original(string $key): mixed
    {
        return $this->originals[$key] ?? null;
    }
}
