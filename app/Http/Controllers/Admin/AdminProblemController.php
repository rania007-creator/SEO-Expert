<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\PlatformProblemStatus;
use App\Enums\PlatformProblemType;
use App\Http\Controllers\Controller;
use App\Models\PlatformProblem;
use App\Services\Admin\PlatformProblemService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminProblemController extends Controller
{
    public function __construct(private PlatformProblemService $problems) {}

    public function index(Request $request): View
    {
        $typeEnum = PlatformProblemType::tryFrom((string) $request->query('type'));
        $type = $typeEnum ? $typeEnum->value : '';
        $statusEnum = PlatformProblemStatus::tryFrom((string) $request->query('status'));
        $status = $statusEnum ? $statusEnum->value : '';

        return view('admin.problems', [
            'problems' => PlatformProblem::query()
                ->when($type !== '', fn ($q) => $q->where('type', $type))
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->orderByDesc('last_detected_at')->orderByDesc('id')->paginate(25)->withQueryString(),
            'type' => $type, 'status' => $status,
            'types' => PlatformProblemType::cases(), 'statuses' => PlatformProblemStatus::cases(),
        ]);
    }

    public function show(PlatformProblem $problem): View
    {
        return view('admin.problem', ['problem' => $problem]);
    }

    public function action(Request $request, PlatformProblem $problem): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:retry_failed_job,unlock_account,mark_waiting,reopen,mark_resolved'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($problem->status === PlatformProblemStatus::Resolved) {
            return back()->with('error', 'A resolved problem is final. A new occurrence creates a new problem.');
        }

        switch ($data['action']) {
            case 'retry_failed_job':
                $ok = $problem->type === PlatformProblemType::FailedJob && $this->problems->retryFailedJob($problem, $request->user());
                break;
            case 'unlock_account':
                $ok = $problem->type === PlatformProblemType::LockedAccount && $this->problems->unlockAccount($problem, $request->user());
                break;
            case 'mark_waiting':
                $this->problems->transition($problem, PlatformProblemStatus::Waiting, $request->user(), $data['note'] ?? null);

                return back()->with('success', 'Marked as waiting: the cause is outside the platform.');
            case 'reopen':
                $this->problems->transition($problem, PlatformProblemStatus::Open, $request->user(), $data['note'] ?? null);

                return back()->with('success', 'Problem reopened.');
            default:
                $this->problems->transition($problem, PlatformProblemStatus::Resolved, $request->user(), $data['note'] ?? null);

                return back()->with('success', 'Problem resolved.');
        }

        return $ok
            ? back()->with('success', 'Action completed. Check that the problem is gone, then mark it resolved.')
            : back()->with('error', 'The action failed and the problem stays open: '.($problem->fresh()->last_action_error ?? 'this action does not apply to this problem.'));
    }
}
