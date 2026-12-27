<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Models\Project;
use App\Services\Reports\ReportBranding;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Save the report branding: owner and SEO manager (`manage`). Text only; the logo has its own upload route. */
class UpdateReportBrandingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && (bool) $this->user()?->can('manage', $project);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:160'],
            'accent' => ['required', Rule::in(array_keys(ReportBranding::ACCENTS))],
            'prepared_by' => ['nullable', 'string', 'max:120'],
            'client' => ['nullable', 'string', 'max:120'],
        ];
    }
}
