<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Report;
use App\Services\Dashboard\DashboardService;
use App\Services\Reports\Sections\CompletedActionsSection;
use App\Services\Reports\Sections\ContentSection;
use App\Services\Reports\Sections\ExecutiveSummarySection;
use App\Services\Reports\Sections\KeywordsSection;
use App\Services\Reports\Sections\NextStepsSection;
use App\Services\Reports\Sections\OnPageSection;
use App\Services\Reports\Sections\OpportunitiesSection;
use App\Services\Reports\Sections\RecommendationsSection;
use App\Services\Reports\Sections\Section;
use App\Services\Reports\Sections\SeoHealthSection;
use App\Services\Reports\Sections\TechnicalSection;
use App\Services\Reports\Sections\TrafficSection;
use Carbon\CarbonImmutable;
use RuntimeException;
use Throwable;

/**
 * Builds the data of one report (guide M12.4): the chosen sections, in the fixed order of `seo.reports.sections`, each from its section
 * builder. Every number comes from DashboardService through one ReportContext, so the report and the dashboard agree for the same period.
 */
class ReportBuilder
{
    /** @var array<string, class-string<Section>> */
    public const SECTIONS = [
        'executive_summary' => ExecutiveSummarySection::class,
        'seo_health' => SeoHealthSection::class,
        'technical' => TechnicalSection::class,
        'on_page' => OnPageSection::class,
        'keywords' => KeywordsSection::class,
        'traffic' => TrafficSection::class,
        'content' => ContentSection::class,
        'opportunities' => OpportunitiesSection::class,
        'completed_actions' => CompletedActionsSection::class,
        'recommendations' => RecommendationsSection::class,
        'next_steps' => NextStepsSection::class,
    ];

    public function __construct(private DashboardService $dashboard) {}

    /** The section keys in their fixed order. @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::SECTIONS);
    }

    /** @param list<string> $chosen @return list<string> the chosen keys in the fixed order, unknown keys dropped */
    public static function order(array $chosen): array
    {
        return array_values(array_filter(self::keys(), fn (string $k) => in_array($k, $chosen, true)));
    }

    /** @return list<array{key: string, label: string, text: string, default: bool}> */
    public static function catalogue(): array
    {
        $text = [
            'executive_summary' => [__('The main numbers and what changed, in plain sentences written from fixed templates (no AI).'), true],
            'seo_health' => [__('The health score and its five groups.'), true],
            'technical' => [__('Crawl findings: status codes, redirects, indexing.'), true],
            'on_page' => [__('Titles, descriptions, headings and images.'), true],
            'keywords' => [__('Rankings, movers and quick wins.'), true],
            'traffic' => [__('Clicks, impressions, CTR, position, users and sessions.'), true],
            'content' => [__('Best and weakest pages, thin and duplicate content.'), false],
            'opportunities' => [__('Ranked chances to gain clicks.'), false],
            'completed_actions' => [__('Changes that were approved, applied and verified.'), false],
            'recommendations' => [__('What the AI Assistant suggests next.'), false],
            'next_steps' => [__('A short, prioritised to-do list.'), true],
        ];
        $out = [];
        foreach (self::SECTIONS as $key => $class) {
            $out[] = ['key' => $key, 'label' => app($class)->label(), 'text' => $text[$key][0], 'default' => $text[$key][1]];
        }

        return $out;
    }

    /**
     * @return array{sections: list<array{key: string, label: string, data: array<string, mixed>}>}
     *
     * @throws ReportBuildException naming the section that failed
     */
    public function build(Report $report): array
    {
        $ctx = new ReportContext($report->project, CarbonImmutable::parse($report->period_start->toDateString()), CarbonImmutable::parse($report->period_end->toDateString()),
            $this->dashboard, (int) config('seo.reports.top_n', 20));
        $out = [];
        foreach (self::order((array) $report->sections) as $key) {
            /** @var Section $section */
            $section = app(self::SECTIONS[$key]);
            try {
                $out[] = ['key' => $key, 'label' => $section->label(), 'data' => $section->build($ctx)];
            } catch (Throwable $e) {
                throw new ReportBuildException($section->label(), $e);
            }
        }
        if ($out === []) {
            throw new RuntimeException('No section was chosen.');
        }

        return ['sections' => $out];
    }
}
