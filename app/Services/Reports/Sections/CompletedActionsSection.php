<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Models\Action;
use App\Services\Reports\ReportContext;

class CompletedActionsSection extends AbstractSection
{
    public function key(): string
    {
        return 'completed_actions';
    }

    public function label(): string
    {
        return __('Completed actions');
    }

    public function build(ReportContext $ctx): array
    {
        $base = fn () => Action::query()->where('project_id', $ctx->project->id)->where('status', 'completed')
            ->whereBetween('completed_at', [$ctx->from->startOfDay(), $ctx->to->endOfDay()]);
        $rows = $base()->latest('completed_at')->orderByDesc('id')->limit($ctx->topN)->get(['id', 'title', 'type', 'completed_at', 'verification_status', 'rolled_back_at']);

        return [
            'total' => (int) $base()->count(),
            'verified' => (int) $base()->where('verification_status', 'verified')->count(),
            'rolled_back' => (int) $base()->whereNotNull('rolled_back_at')->count(),
            'rows' => $rows->map(fn (Action $a) => [
                'title' => $a->title, 'type' => $a->type->label(), 'date' => $a->completed_at?->toDateString(),
                'verification' => $a->rolled_back_at !== null ? __('Rolled back') : ucfirst((string) ($a->verification_status ?? __('not checked'))),
            ])->all(),
        ];
    }
}
