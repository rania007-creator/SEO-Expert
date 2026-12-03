<?php

declare(strict_types=1);

namespace App\Support;

/** Injected so the crawler's politeness delay never sleeps in tests (swap for FakeSleeper). */
class Sleeper
{
    public function sleepMs(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            usleep($milliseconds * 1000);
        }
    }
}
