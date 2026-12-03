<?php

declare(strict_types=1);

namespace App\Support;

/** Records requested sleeps instead of sleeping. */
class FakeSleeper extends Sleeper
{
    /** @var list<int> */
    public array $sleeps = [];

    public function sleepMs(int $milliseconds): void
    {
        $this->sleeps[] = $milliseconds;
    }
}
