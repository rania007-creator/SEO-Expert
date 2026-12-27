<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Models\Project;
use App\Services\Reports\ReportBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Generate a report: owner and SEO manager (`manage`). */
class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && (bool) $this->user()?->can('manage', $project);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ReportPeriodRules::rules() + [
            'title' => ['required', 'string', 'max:'.(int) config('seo.reports.max_title', 120)],
            'sections' => ['required', 'array', 'min:1', 'max:'.count(ReportBuilder::SECTIONS)],
            'sections.*' => ['string', 'distinct', Rule::in(ReportBuilder::keys())],
            'notes' => ['nullable', 'string', 'max:'.(int) config('seo.reports.max_notes', 1000)],
        ];
    }

    public function after(): array
    {
        return [fn (Validator $v) => ReportPeriodRules::check($v)];
    }
}
