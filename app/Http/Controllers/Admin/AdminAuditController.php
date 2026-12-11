<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AdminBack;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-51 / decision C2: platform-wide audit log, strictly READ-ONLY (the only write here is the audit row of an export).
 * It is a second view next to the owner-only project log; that view is not changed.
 */
class AdminAuditController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $dateError = $filters['from'] !== '' && $filters['to'] !== '' && $filters['to'] < $filters['from'];
        if ($dateError) {
            $filters['to'] = '';
        }

        return view('admin.audit', [
            'dateError' => $dateError,
            'logs' => $this->query($filters)->orderByDesc('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'events' => AuditLog::query()->select('event')->distinct()->orderBy('event')->pluck('event'),
            'users' => User::query()->whereIn('id', AuditLog::query()->select('user_id')->whereNotNull('user_id')->distinct())->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function show(Request $request, AuditLog $log): View
    {
        return view('admin.audit-show', [
            'back' => AdminBack::url($request, 'admin.audit'), 'log' => $log, 'actor' => $log->user_id ? User::query()->find($log->user_id, ['id', 'name', 'email']) : null]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $query = $this->query($filters)->orderBy('id')->limit(10000);
        $this->audit->log('audit.exported', null, meta: ['scope' => 'platform', 'filters' => array_filter($filters)]);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            Csv::bom($out);
            Csv::row($out, ['id', 'time_utc', 'event', 'project_id', 'user_id', 'subject_type', 'subject_id', 'ip']);
            foreach ($query->cursor() as $log) {
                Csv::row($out, [Csv::cell($log->id, 'number'), Csv::cell($log->created_at), Csv::cell($log->event), Csv::cell($log->project_id, 'number'),
                    Csv::cell($log->user_id, 'number'), Csv::cell($log->subject_type), Csv::cell($log->subject_id, 'number'), Csv::cell($log->ip)]);
            }
            fclose($out);
        }, 'platform-audit-log.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{project: string, user: string, event: string, from: string, to: string} */
    private function filters(Request $request): array
    {
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : '';
        $id = fn ($v) => is_string($v) && ctype_digit($v) ? $v : '';

        return [
            'project' => $id($request->query('project')),
            'user' => $id($request->query('user')),
            'event' => mb_substr(trim((string) $request->query('event', '')), 0, 100),
            'from' => $date($request->query('from')),
            'to' => $date($request->query('to')),
        ];
    }

    /** @param  array<string, string>  $f
     * @return Builder<AuditLog> */
    private function query(array $f): Builder
    {
        return AuditLog::query()
            ->when($f['project'] !== '', fn ($q) => $q->where('project_id', (int) $f['project']))
            ->when($f['user'] !== '', fn ($q) => $q->where('user_id', (int) $f['user']))
            ->when($f['event'] !== '', fn ($q) => $q->where('event', $f['event']))
            ->when($f['from'] !== '', fn ($q) => $q->where('created_at', '>=', $f['from'].' 00:00:00'))
            ->when($f['to'] !== '', fn ($q) => $q->where('created_at', '<=', $f['to'].' 23:59:59'));
    }
}
