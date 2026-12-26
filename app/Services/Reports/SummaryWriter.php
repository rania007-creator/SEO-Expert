<?php

declare(strict_types=1);

namespace App\Services\Reports;

/**
 * The executive summary of a report, written from the numbers with FIXED sentence templates (guide M12.4: no dependency on AI). Every input
 * may be missing, zero, negative or not a number: such a value never produces a misleading sentence (no "rose by NaN%", no "fell by 0%").
 */
final class SummaryWriter
{
    /**
     * @param  array<string, mixed>  $f  clicks, clicks_change, impressions, impressions_change, ctr, position, position_before, health, health_before,
     *                                   critical, important, ranking, top10, quick_wins, actions_done, has_search, has_crawl
     * @return list<string>
     */
    public static function sentences(array $f): array
    {
        $out = [];
        $num = fn (string $k) => self::number($f[$k] ?? null);

        if (($f['has_search'] ?? false) === true && $num('clicks') !== null) {
            $clicks = (int) $num('clicks');
            $change = $num('clicks_change');
            $out[] = match (true) {
                $change === null => __('Organic search brought :c clicks in this period; there is no earlier period to compare with.', ['c' => number_format($clicks)]),
                abs($change) < 0.5 => __('Organic clicks were stable at :c compared with the previous period.', ['c' => number_format($clicks)]),
                $change > 0 => __('Organic clicks rose :p% to :c compared with the previous period.', ['p' => self::pct($change), 'c' => number_format($clicks)]),
                default => __('Organic clicks fell :p% to :c compared with the previous period.', ['p' => self::pct($change), 'c' => number_format($clicks)]),
            };
            $impressions = $num('impressions');
            if ($impressions !== null && $impressions > 0) {
                $out[] = __('Pages were shown :i times in Google with an average click-through rate of :ctr%.', ['i' => number_format((int) $impressions), 'ctr' => number_format((float) ($num('ctr') ?? 0), 2)]);
            }
            $pos = $num('position');
            $before = $num('position_before');
            if ($pos !== null && $pos > 0) {
                $out[] = match (true) {
                    $before === null || $before <= 0 || abs($pos - $before) < 0.1 => __('The average position was :p.', ['p' => number_format($pos, 1)]),
                    $pos < $before => __('The average position improved from :b to :p.', ['b' => number_format($before, 1), 'p' => number_format($pos, 1)]),
                    default => __('The average position dropped from :b to :p.', ['b' => number_format($before, 1), 'p' => number_format($pos, 1)]),
                };
            }
        } else {
            $out[] = __('No Search Console data is available for this period, so traffic numbers are not included.');
        }

        $health = $num('health');
        if (($f['has_crawl'] ?? false) === true && $health !== null) {
            $before = $num('health_before');
            $diff = $before === null ? null : (int) round($health - $before);
            $out[] = match (true) {
                $diff === null || $diff === 0 => __('The SEO health score is :s out of 100.', ['s' => (int) $health]),
                $diff > 0 => __('The SEO health score is :s out of 100, up :d points since the previous audit.', ['s' => (int) $health, 'd' => $diff]),
                default => __('The SEO health score is :s out of 100, down :d points since the previous audit.', ['s' => (int) $health, 'd' => abs($diff)]),
            };
            $critical = (int) max(0, $num('critical') ?? 0);
            $out[] = $critical > 0
                ? trans_choice('{1} One critical issue needs attention first.|[2,*] :n critical issues need attention first.', $critical, ['n' => $critical])
                : __('No critical issues are open.');
        } else {
            $out[] = __('No audited crawl is available yet, so the health score is not included.');
        }

        $ranking = (int) max(0, $num('ranking') ?? 0);
        if ($ranking > 0) {
            $out[] = __(':r keywords rank, :t of them in the top 10.', ['r' => number_format($ranking), 't' => number_format((int) max(0, $num('top10') ?? 0))]);
        }
        $wins = (int) max(0, $num('quick_wins') ?? 0);
        if ($wins > 0) {
            $out[] = trans_choice('{1} One quick win could bring more clicks with little effort.|[2,*] :n quick wins could bring more clicks with little effort.', $wins, ['n' => $wins]);
        }
        $done = (int) max(0, $num('actions_done') ?? 0);
        $out[] = $done > 0
            ? trans_choice('{1} One approved change was applied in this period.|[2,*] :n approved changes were applied in this period.', $done, ['n' => $done])
            : __('No approved changes were applied in this period.');

        return $out;
    }

    /** A finite number, or null (null, "", NaN, INF, non-numeric). */
    public static function number(mixed $v): ?float
    {
        if ($v === null || $v === '' || ! is_numeric($v)) {
            return null;
        }
        $f = (float) $v;

        return is_finite($f) ? $f : null;
    }

    private static function pct(float $p): string
    {
        return number_format(abs($p), 1);
    }
}
