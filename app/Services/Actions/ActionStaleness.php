<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Models\Action;

/**
 * Stale-approval support (guide M9.7): has the live value changed since the action was created, so the approval was given for something that no
 * longer matches? Three answers: true (the page changed), false (unchanged) and null (cannot be known).
 *
 * An UNKNOWN original value (`current_known` = false: the recommendation had no crawled page) is never proof of change, and an empty value that
 * was really read is a real value. When the original is unknown, `captureBaseline()` reads the live value before the first write, so the previous
 * value is stored (guide R11 d) and later conflicts are still detected.
 */
class ActionStaleness
{
    public function __construct(private ActionPageReader $reader) {}

    public function isStale(Action $action): ?bool
    {
        if (! config('seo.actions.stale_check') || ! $this->readable($action) || ! $action->current_known) {
            return null;
        }
        $r = $this->reader->read($action);
        if (! $this->usable($r)) {
            return null;   // unreachable page, error status or unreadable value: not proof of change
        }

        // The page already shows the approved value (e.g. a write whose answer was lost): not stale; the executor then writes nothing.
        if ($this->norm((string) $r['value']) === $this->norm((string) $action->effectiveValue())) {
            return false;
        }

        return $this->norm((string) $r['value']) !== $this->norm((string) $action->current_value);
    }

    /**
     * Stores the live value as the original when it was unknown. Returns false when it was needed but could not be read.
     */
    public function captureBaseline(Action $action): bool
    {
        if ($action->current_known || ! $this->readable($action)) {
            return true;
        }
        $r = $this->reader->read($action);
        if (! $this->usable($r)) {
            return false;
        }
        $action->forceFill(['current_value' => (string) $r['value'], 'current_known' => true])->save();

        return true;
    }

    private function readable(Action $action): bool
    {
        return in_array($action->type, ActionFactory::READABLE, true);
    }

    /** @param array{ok: bool, status: ?int, value: ?string, error: ?string, final_url: ?string, redirected: bool} $r */
    private function usable(array $r): bool
    {
        return $r['ok'] && $r['status'] !== null && $r['status'] >= 200 && $r['status'] < 300;
    }

    private function norm(string $v): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $v));
    }
}
