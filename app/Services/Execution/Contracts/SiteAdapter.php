<?php

declare(strict_types=1);

namespace App\Services\Execution\Contracts;

use App\Enums\ActionType;
use App\Models\Action;
use App\Services\Execution\ConnectionResult;
use App\Services\Execution\PlannedChange;
use App\Services\Execution\SiteException;

/**
 * One connected website (Module 10). Reading is always safe; `write` is the only call that changes the website and it is a compare-and-set:
 * the website keeps its value when it no longer holds `$expected`. Every problem is a SiteException with a clear, user-facing message.
 */
interface SiteAdapter
{
    /** `wordpress` or `custom_api`. */
    public function provider(): string;

    /** Reads site information and permissions; never writes. */
    public function testConnection(): ConnectionResult;

    /** Null when this action type can be applied through this website, otherwise the reason it cannot. */
    public function unsupportedReason(ActionType $type): ?string;

    /**
     * Read-only: finds the page and works out the exact change (before and after) for this action.
     *
     * @throws SiteException
     */
    public function plan(Action $action): PlannedChange;

    /**
     * The value the website holds now for the planned resource and field.
     *
     * @throws SiteException
     */
    public function read(PlannedChange $change): ?string;

    /**
     * Writes `$value` only if the website still holds `$expected` (null value = remove, used for redirects).
     *
     * @throws SiteException
     */
    public function write(PlannedChange $change, ?string $value, ?string $expected): void;

    /** @return list<string> "METHOD /path → status" lines of this adapter's requests, without credentials or bodies. */
    public function requestLog(): array;
}
