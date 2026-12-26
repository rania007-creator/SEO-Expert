<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\StoreReportScheduleRequest;
use App\Models\Project;
use App\Models\ReportSchedule;
use App\Services\Audit\AuditLogger;
use App\Services\Reports\ReportBuilder;
use App\Services\Reports\ReportScheduler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Weekly or monthly report schedules (guide M12.6). Owner and SEO manager only (`manage`). */
class ReportSchedulesController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function store(StoreReportScheduleRequest $request, Project $project): JsonResponse
    {
        $d = $request->validated();
        $s = new ReportSchedule([
            'project_id' => $project->id, 'user_id' => $request->user()->id, 'title' => trim($d['title']), 'frequency' => $d['frequency'],
            'day' => $d['frequency'] === 'weekly' ? $d['day'] : (string) (int) $d['day'], 'time' => $d['time'],
            'sections' => ReportBuilder::order($d['sections']), 'recipients' => array_values(array_map('intval', $d['recipients'])), 'active' => true,
        ]);
        $s->next_run_at = Carbon::instance(ReportScheduler::nextRun($s));
        $s->save();
        $this->audit->logSafely('report.schedule_created', $project, [], ['title' => $s->title, 'frequency' => $s->frequency, 'day' => $s->day, 'time' => $s->time], [], $s, $request->user());

        return response()->json(['schedule' => self::row($s), 'message' => __('Schedule saved. The next report is created on :d.', ['d' => $s->next_run_at->format('M j, Y H:i').' UTC'])], 201);
    }

    /** Pause or resume. */
    public function update(Request $request, Project $project, ReportSchedule $schedule): JsonResponse
    {
        $this->authorize('manage', $project);
        abort_unless($schedule->project_id === $project->id, 404);
        $active = (bool) $request->validate(['active' => ['required', 'boolean']])['active'];
        $schedule->active = $active;
        $schedule->next_run_at = $active ? Carbon::instance(ReportScheduler::nextRun($schedule)) : null;
        $schedule->save();
        $this->audit->logSafely($active ? 'report.schedule_resumed' : 'report.schedule_paused', $project, [], ['title' => $schedule->title], [], $schedule, $request->user());

        return response()->json(['schedule' => self::row($schedule), 'message' => $active ? __('Schedule resumed.') : __('Schedule paused.')]);
    }

    public function destroy(Request $request, Project $project, ReportSchedule $schedule): JsonResponse
    {
        $this->authorize('manage', $project);
        abort_unless($schedule->project_id === $project->id, 404);
        $this->audit->logSafely('report.schedule_deleted', $project, ['title' => $schedule->title], [], [], $schedule, $request->user());
        $schedule->delete();

        return response()->json(['message' => __('Schedule removed. Reports it already created are kept.')]);
    }

    /** @return array<string, mixed> */
    public static function row(ReportSchedule $s): array
    {
        return ['id' => $s->id, 'title' => $s->title, 'frequency' => $s->frequency, 'day' => $s->day, 'time' => $s->time, 'sections' => (array) $s->sections,
            'recipients' => array_map('intval', (array) $s->recipients), 'active' => $s->active, 'next' => $s->next_run_at?->toIso8601String()];
    }

    /** @return list<array<string, mixed>> */
    public static function rows(Project $project): array
    {
        return ReportSchedule::query()->where('project_id', $project->id)->orderBy('id')->get()->map(fn (ReportSchedule $s) => self::row($s))->all();
    }
}
