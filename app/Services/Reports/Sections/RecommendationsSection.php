<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Services\Reports\ReportContext;
use Illuminate\Support\Facades\DB;

class RecommendationsSection extends AbstractSection
{
    public function key(): string
    {
        return 'recommendations';
    }

    public function label(): string
    {
        return __('Recommendations');
    }

    public function build(ReportContext $ctx): array
    {
        $base = fn () => DB::table('recommendations')->where('project_id', $ctx->project->id)->whereIn('status', ['new', 'accepted']);

        return [
            'total' => (int) $base()->count(),
            'rows' => $base()->orderByDesc('score')->orderBy('id')->limit($ctx->topN)->get(['title', 'priority', 'impact', 'effort', 'status'])
                ->map(fn ($r) => ['title' => (string) $r->title, 'priority' => ucfirst((string) $r->priority), 'impact' => ucfirst((string) $r->impact), 'effort' => ucfirst((string) $r->effort), 'status' => ucfirst((string) $r->status)])->all(),
        ];
    }
}
