<?php

namespace Tests\Unit;

use App\Enums\ActionType;
use App\Support\Clock;
use App\Support\Queues;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class QueuesAndClockTest extends TestCase
{
    public function test_queue_priority_order(): void
    {
        $this->assertSame(['execution', 'ai', 'crawl', 'sync', 'reports', 'default'], Queues::all());
    }

    public function test_clock_follows_test_now(): void
    {
        Carbon::setTestNow('2026-03-01 10:30:00');
        $this->assertSame('2026-03-01 10:30:00', Clock::now()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-01 00:00:00', Clock::today()->format('Y-m-d H:i:s'));
        Carbon::setTestNow();
    }

    public function test_every_action_type_has_a_risk_level(): void
    {
        foreach (ActionType::cases() as $type) {
            $this->assertContains(config('seo.actions.risk.'.$type->value), ['low', 'high'], $type->value);
        }
    }

    public function test_group_weights_sum_to_one(): void
    {
        $this->assertEqualsWithDelta(1.0, array_sum(config('seo.score.group_weights')), 0.0001);
    }
}
