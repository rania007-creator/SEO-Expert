<?php

declare(strict_types=1);

namespace Tests\Unit\Reports;

use App\Models\Report;
use App\Models\ReportSchedule;
use App\Services\Reports\ReportBuilder;
use App\Services\Reports\ReportScheduler;
use App\Services\Reports\ReportService;
use App\Services\Reports\SummaryWriter;
use App\Services\Reports\SvgChart;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** Module 12 unit tests (guide M12 testing): summary templates, SVG charts, CSV escaping, share tokens, section catalogue, schedule dates. */
class ReportBuildingBlocksTest extends TestCase
{
    /** @return array<string, mixed> */
    private function facts(array $over = []): array
    {
        return $over + ['has_search' => true, 'has_crawl' => true, 'clicks' => 1200, 'clicks_change' => 12.5, 'impressions' => 40000, 'impressions_change' => 3.0,
            'ctr' => 3.0, 'position' => 8.4, 'position_before' => 9.1, 'health' => 72, 'health_before' => 68, 'critical' => 3, 'important' => 10,
            'ranking' => 150, 'top10' => 40, 'quick_wins' => 5, 'actions_done' => 2];
    }

    public function test_summary_uses_fixed_templates_with_the_numbers(): void
    {
        $s = implode(' ', SummaryWriter::sentences($this->facts()));

        $this->assertStringContainsString('Organic clicks rose 12.5% to 1,200', $s);
        $this->assertStringContainsString('improved from 9.1 to 8.4', $s);
        $this->assertStringContainsString('72 out of 100, up 4 points', $s);
        $this->assertStringContainsString('3 critical issues', $s);
    }

    public function test_summary_handles_zero_negative_and_missing_values(): void
    {
        $fell = implode(' ', SummaryWriter::sentences($this->facts(['clicks_change' => -20.0, 'health_before' => 80])));
        $this->assertStringContainsString('fell 20.0% to 1,200', $fell);
        $this->assertStringContainsString('down 8 points', $fell);

        $zero = implode(' ', SummaryWriter::sentences($this->facts(['clicks' => 0, 'clicks_change' => null, 'impressions' => 0, 'critical' => 0])));
        $this->assertStringContainsString('there is no earlier period to compare with', $zero);
        $this->assertStringContainsString('No critical issues are open.', $zero);
        $this->assertStringContainsString('Organic search brought 0 clicks', $zero);

        $none = implode(' ', SummaryWriter::sentences(['has_search' => false, 'has_crawl' => false]));
        $this->assertStringContainsString('No Search Console data is available', $none);
    }

    public function test_summary_never_prints_nan_or_infinity(): void
    {
        $s = implode(' ', SummaryWriter::sentences($this->facts(['clicks_change' => NAN, 'ctr' => INF, 'position' => NAN, 'health' => NAN])));

        $this->assertStringNotContainsString('NAN', strtoupper($s));
        $this->assertStringNotContainsString('INF', strtoupper($s));
        $this->assertNull(SummaryWriter::number(NAN));
        $this->assertNull(SummaryWriter::number('abc'));
        $this->assertSame(5.0, SummaryWriter::number('5'));
    }

    public function test_svg_chart_is_valid_xml_escapes_labels_and_keeps_gaps(): void
    {
        $svg = SvgChart::line(['<script>alert(1)</script>', 'b', 'c', 'd'], [10, null, 30, 40]);

        $this->assertNotFalse(simplexml_load_string($svg), 'The SVG must be well-formed XML.');
        $this->assertStringNotContainsString('<script>', $svg);
        $this->assertStringContainsString('&lt;script&gt;', $svg);
        // The missing day splits the series: the lone first value is a dot, the last two values a line. No fake zero is drawn.
        $this->assertSame(1, substr_count($svg, '<polyline'));
        $this->assertSame(1, substr_count($svg, '<circle'));

        $bars = SvgChart::bars(['Top 3', '4–10'], [5, 0]);
        $this->assertNotFalse(simplexml_load_string($bars));
        $this->assertStringStartsWith('data:image/svg+xml;base64,', SvgChart::dataUri($bars));
        $this->assertNotFalse(simplexml_load_string(SvgChart::line([], [])), 'An empty series still renders.');
    }

    public function test_csv_cells_are_protected_against_formula_injection(): void
    {
        foreach (['=HYPERLINK("x")', '+1', '-2+3', '@SUM(A1)', ' =1+1'] as $evil) {
            $this->assertStringStartsWith("'", Csv::cell($evil));
        }
        $this->assertSame('-5', Csv::cell(-5, 'number'));
        $this->assertSame('plain text', Csv::cell("plain\n text"));
        $this->assertSame('x', Csv::cell("\tx"), 'Leading whitespace such as a tab is removed.');
    }

    public function test_share_token_is_stored_only_as_a_sha256_hash(): void
    {
        $this->assertSame(hash('sha256', 'abc'), ReportService::hash('abc'));
        $this->assertSame(64, strlen(ReportService::hash('x')));
        $this->assertContains('share_token_hash', (new Report)->getHidden());
    }

    public function test_section_catalogue_has_the_eleven_sections_in_a_fixed_order(): void
    {
        $this->assertSame(['executive_summary', 'seo_health', 'technical', 'on_page', 'keywords', 'traffic', 'content', 'opportunities', 'completed_actions', 'recommendations', 'next_steps'], ReportBuilder::keys());
        $this->assertSame(['executive_summary', 'traffic', 'next_steps'], ReportBuilder::order(['next_steps', 'traffic', 'executive_summary', 'traffic']));
        $this->assertSame([], ReportBuilder::order(['bogus']));
    }

    public function test_schedule_dates(): void
    {
        $weekly = new ReportSchedule(['frequency' => 'weekly', 'day' => 'monday', 'time' => '06:00']);
        $after = CarbonImmutable::parse('2026-12-23 10:00', 'UTC'); // a Wednesday
        $this->assertSame('2026-12-28 06:00', ReportScheduler::nextRun($weekly, $after)->format('Y-m-d H:i'));
        $this->assertSame(['2026-12-21', '2026-12-27'], array_map(fn ($d) => $d->toDateString(), array_values(ReportScheduler::period($weekly, CarbonImmutable::parse('2026-12-28 06:00', 'UTC')))));

        $monthly = new ReportSchedule(['frequency' => 'monthly', 'day' => '1', 'time' => '07:30']);
        $this->assertSame('2027-01-01 07:30', ReportScheduler::nextRun($monthly, $after)->format('Y-m-d H:i'));
        $this->assertSame(['2026-12-01', '2026-12-31'], array_map(fn ($d) => $d->toDateString(), array_values(ReportScheduler::period($monthly, CarbonImmutable::parse('2027-01-01 07:30', 'UTC')))));
        $this->assertSame('2026-12-28 06:00', ReportScheduler::nextRun($weekly, CarbonImmutable::parse('2026-12-28 05:59', 'UTC'))->format('Y-m-d H:i'), 'The same day counts while the time has not passed.');
    }
}
