<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Models\Action;
use App\Services\Reports\ReportContext;

/** A short, prioritised to-do list, written from fixed templates (no AI). */
class NextStepsSection extends AbstractSection
{
    public function key(): string
    {
        return 'next_steps';
    }

    public function label(): string
    {
        return __('Next steps');
    }

    public function build(ReportContext $ctx): array
    {
        $steps = [];
        foreach ($ctx->dashboard->nextSteps($ctx->project, $ctx->crawl()) as $s) {
            if (! $s['done']) {
                $steps[] = $s['title'].': '.$s['text'];
            }
        }
        foreach (array_slice($ctx->issues()['top'], 0, 3) as $i) {
            if ($i['severity'] !== 'opportunity') {
                $steps[] = trans_choice('{1} Fix ":t" (one occurrence).|[2,*] Fix ":t" (:n occurrences).', $i['count'], ['t' => $i['label'], 'n' => $i['count']]);
            }
        }
        $pending = (int) Action::query()->where('project_id', $ctx->project->id)->where('status', 'pending_approval')->count();
        if ($pending > 0) {
            $steps[] = trans_choice('{1} Review the change waiting for approval in the Action Center.|[2,*] Review the :n changes waiting for approval in the Action Center.', $pending, ['n' => $pending]);
        }
        foreach (array_slice($ctx->keywords()['quick_wins'], 0, 2) as $w) {
            $steps[] = __('Improve the page ranking for ":k" (position :p): about :g more clicks are possible.', ['k' => $w['keyword'], 'p' => number_format($w['position'], 1), 'g' => number_format($w['gain'])]);
        }
        if ($steps === []) {
            $steps[] = __('Keep monitoring: no urgent work is open right now.');
        }

        return ['steps' => array_slice($steps, 0, 8)];
    }
}
