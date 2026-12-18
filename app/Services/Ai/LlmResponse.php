<?php

declare(strict_types=1);

namespace App\Services\Ai;

final readonly class LlmResponse
{
    public function __construct(public string $text, public int $tokensIn = 0, public int $tokensOut = 0, public ?string $model = null) {}
}
