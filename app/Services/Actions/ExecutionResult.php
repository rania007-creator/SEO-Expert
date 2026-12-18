<?php

declare(strict_types=1);

namespace App\Services\Actions;

/** What an executor reports. `success` only when the website confirmed the write. */
final class ExecutionResult
{
    private function __construct(public readonly string $outcome, public readonly string $message) {}

    public static function success(string $message = 'Applied to the website.'): self
    {
        return new self('success', $message);
    }

    public static function failure(string $message): self
    {
        return new self('failed', $message);
    }

    /** Nothing was attempted (no integration, unsupported type): the action keeps its status. */
    public static function blocked(string $message): self
    {
        return new self('blocked', $message);
    }

    public function ok(): bool
    {
        return $this->outcome === 'success';
    }
}
