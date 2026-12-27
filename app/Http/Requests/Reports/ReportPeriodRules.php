<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/** The date-range rules shared by the report builder and the dashboard's custom range: real dates, start ≤ end, before today, ≤ 366 days. */
final class ReportPeriodRules
{
    /** @return array<string, list<string>> */
    public static function rules(string $from = 'period_start', string $to = 'period_end'): array
    {
        return [
            $from => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            $to => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$from],
        ];
    }

    public static function check(Validator $v, string $from = 'period_start', string $to = 'period_end', bool $allowToday = false): void
    {
        if ($v->errors()->hasAny([$from, $to])) {
            return;
        }
        $a = CarbonImmutable::createFromFormat('!Y-m-d', (string) $v->getData()[$from]);
        $b = CarbonImmutable::createFromFormat('!Y-m-d', (string) $v->getData()[$to]);
        if ($a === null || $b === null) {
            return;
        }
        $today = CarbonImmutable::today();
        if ($allowToday ? $b->gt($today) : $b->gte($today)) {
            $v->errors()->add($to, $allowToday ? __('The period cannot end in the future.') : __('The period must end before today: today\'s data is not complete.'));
        }
        $max = (int) config('seo.reports.max_days', 366);
        if ($a->diffInDays($b) + 1 > $max) {
            $v->errors()->add($to, __('A period covers at most :n days.', ['n' => $max]));
        }
    }
}
