<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Models\Project;
use App\Models\ReportSchedule;
use App\Services\Reports\ReportBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Create a schedule: owner and SEO manager (`manage`). Recipients must be members of the project. */
class StoreReportScheduleRequest extends FormRequest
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
            'frequency' => ['required', Rule::in(ReportSchedule::FREQUENCIES)],
            'day' => ['required', 'string', 'max:10'],
            'time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'sections' => ['required', 'array', 'min:1'],
            'sections.*' => ['string', 'distinct', Rule::in(ReportBuilder::keys())],
            'recipients' => ['required', 'array', 'min:1', 'max:200'],
            'recipients.*' => ['integer', 'distinct'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $d = $v->getData();
            if (($d['frequency'] ?? null) === 'weekly' && ! in_array($d['day'] ?? null, ReportSchedule::WEEKDAYS, true)) {
                $v->errors()->add('day', __('Choose a day of the week.'));
            }
            if (($d['frequency'] ?? null) === 'monthly' && (! ctype_digit((string) ($d['day'] ?? '')) || (int) $d['day'] < 1 || (int) $d['day'] > 28)) {
                $v->errors()->add('day', __('Choose a day from 1 to 28.'));
            }
            /** @var Project $project */
            $project = $this->route('project');
            $ids = array_map('intval', (array) ($d['recipients'] ?? []));
            if ($ids !== [] && $project->members()->whereIn('users.id', $ids)->count() !== count(array_unique($ids))) {
                $v->errors()->add('recipients', __('Choose members of this project only.'));
            }
        }];
    }
}
