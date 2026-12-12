<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\PlatformAlertType;
use App\Enums\PlatformProblemStatus;
use App\Enums\PlatformProblemType;
use App\Models\PlatformProblem;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Clock;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Throwable;

/**
 * Platform-level problems (FR-51). Grouped by fingerprint; actions are an allow-list that restarts platform jobs or
 * clears a login lock and never touches the SEO content, actions or integrations of a project (decision C8).
 */
class PlatformProblemService
{
    public function __construct(
        private AuditLogger $audit,
        private PlatformAlertService $alerts,
        private AdminUserService $users,
    ) {}

    /**
     * Creates the problem, or counts one more occurrence of the open one with the same fingerprint (idempotent grouping).
     *
     * @param  array<string, mixed>  $details  must already be free of secrets
     */
    public function record(PlatformProblemType $type, string $title, string $fingerprint, array $details = [], ?int $projectId = null, ?int $userId = null, ?string $sourceRef = null, string $severity = 'warning'): PlatformProblem
    {
        $now = Clock::now();

        $problem = DB::transaction(function () use ($type, $title, $fingerprint, $details, $projectId, $userId, $sourceRef, $severity, $now) {
            $existing = PlatformProblem::query()->where('fingerprint', $fingerprint)
                ->where('status', '!=', PlatformProblemStatus::Resolved->value)->lockForUpdate()->first();

            if ($existing) {
                $existing->forceFill(['occurrences' => $existing->occurrences + 1, 'last_detected_at' => $now, 'details' => $details ?: $existing->details])->save();

                return [$existing, false];
            }

            return [PlatformProblem::create([
                'type' => $type->value, 'severity' => $severity, 'status' => PlatformProblemStatus::Open->value, 'project_id' => $projectId,
                'user_id' => $userId, 'source_ref' => $sourceRef, 'title' => mb_substr($title, 0, 250), 'details' => $details ?: null,
                'fingerprint' => $fingerprint, 'occurrences' => 1, 'first_detected_at' => $now, 'last_detected_at' => $now,
            ]), true];
        });

        [$problem, $created] = $problem;
        if ($created) {
            $this->raiseAlert($problem);
        }
        $this->detectRepeated($problem);

        return $problem;
    }

    public function fromFailedJob(JobFailed $event): ?PlatformProblem
    {
        $name = $event->job->resolveName();
        // A failing alert mail must not create a problem that creates an alert that creates another mail.
        if (str_contains($name, 'SendQueuedNotifications')) {
            return null;
        }
        $queue = (string) $event->job->getQueue();
        $class = class_basename($name);

        return $this->record(
            PlatformProblemType::FailedJob,
            "Job $class failed on queue $queue",
            sha1("failed_job|$name|$queue|".$event->exception::class),
            ['job' => $name, 'queue' => $queue, 'exception' => $event->exception::class, 'message' => $this->redact($event->exception->getMessage())],
            sourceRef: $event->job->uuid(),
        );
    }

    public function recordExpiredIntegration(int $projectId, string $provider, string $status): PlatformProblem
    {
        return $this->record(
            PlatformProblemType::ExpiredIntegration, "Integration $provider is $status", sha1("expired_integration|$projectId|$provider"),
            ['provider' => $provider, 'status' => $status], projectId: $projectId,
        );
    }

    public function recordLockedAccount(string $email): PlatformProblem
    {
        $email = mb_strtolower($email);
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        return $this->record(
            PlatformProblemType::LockedAccount, 'Sign-in locked after repeated failed attempts', sha1("locked_account|$email"),
            ['email' => $email], userId: $user?->id, severity: 'warning',
        );
    }

    public function transition(PlatformProblem $problem, PlatformProblemStatus $to, User $actor, ?string $note = null): PlatformProblem
    {
        if (! $problem->canMoveTo($to)) {
            throw new \DomainException("A {$problem->status->value} problem cannot become {$to->value}.");
        }
        $before = $problem->status->value;
        $problem->forceFill([
            'status' => $to->value,
            'resolved_by' => $to === PlatformProblemStatus::Resolved ? $actor->id : $problem->resolved_by,
            'resolved_at' => $to === PlatformProblemStatus::Resolved ? Clock::now() : $problem->resolved_at,
            'resolution_note' => $to === PlatformProblemStatus::Resolved ? $note : $problem->resolution_note,
        ])->save();

        $event = match ($to) {
            PlatformProblemStatus::Waiting => 'platform_problem.waiting',
            PlatformProblemStatus::Resolved => 'platform_problem.resolved',
            default => 'platform_problem.action_taken',
        };
        $this->audit->log($event, null, ['status' => $before], ['status' => $to->value], ['problem_id' => $problem->id, 'note' => $note], $problem, $actor);

        return $problem;
    }

    /** Restarts one failed job. Only allow-listed queues; never the execution queue. Failure keeps the problem open. */
    public function retryFailedJob(PlatformProblem $problem, User $actor): bool
    {
        return $this->runAction($problem, $actor, 'retry_failed_job', function () use ($problem) {
            $uuid = (string) $problem->source_ref;
            $row = $uuid !== '' ? app('queue.failer')->find($uuid) : null;
            if ($row === null) {
                throw new \RuntimeException('The failed job is no longer in the failed jobs list.');
            }
            if (! $this->isRetryable((string) $row->queue, (string) $row->payload)) {
                throw new \RuntimeException('Jobs on this queue are not restarted from the administration area. Retry them through the Action Center.');
            }
            Queue::connection($row->connection)->pushRaw($row->payload, $row->queue);
            app('queue.failer')->forget($uuid);
        });
    }

    public function unlockAccount(PlatformProblem $problem, User $actor): bool
    {
        return $this->runAction($problem, $actor, 'unlock_account', function () use ($problem) {
            $user = $problem->user_id ? User::query()->find($problem->user_id) : null;
            if ($user === null) {
                throw new \RuntimeException('The account no longer exists.');
            }
            $this->users->unlock($user);
        });
    }

    public function isRetryable(string $queue, string $payload): bool
    {
        if (! in_array($queue, (array) config('seo.admin.retryable_queues', []), true) || $queue === 'execution') {
            return false;
        }
        $name = (string) (json_decode($payload, true)['displayName'] ?? '');

        return ! preg_match('/Execute|Rollback|Execution/i', $name);
    }

    private function runAction(PlatformProblem $problem, User $actor, string $action, \Closure $do): bool
    {
        try {
            $do();
        } catch (Throwable $e) {
            $problem->forceFill(['last_action_error' => mb_substr($this->redact($e->getMessage()), 0, 500)])->save();
            $this->audit->log('platform_problem.action_taken', null, ['status' => $problem->status->value], ['status' => $problem->status->value],
                ['problem_id' => $problem->id, 'action' => $action, 'result' => 'failed'], $problem, $actor);

            return false;
        }
        $problem->forceFill(['last_action_error' => null])->save();
        $this->audit->log('platform_problem.action_taken', null, ['status' => $problem->status->value], ['status' => $problem->status->value],
            ['problem_id' => $problem->id, 'action' => $action, 'result' => 'ok'], $problem, $actor);

        return true;
    }

    private function raiseAlert(PlatformProblem $problem): void
    {
        $type = match ($problem->type) {
            PlatformProblemType::FailedJob, PlatformProblemType::RepeatedError => PlatformAlertType::JobFailed,
            PlatformProblemType::ExpiredIntegration => PlatformAlertType::IntegrationError,
            PlatformProblemType::LockedAccount => PlatformAlertType::SecurityEvent,
        };
        try {
            // Titles are built from class and queue names only: no exception text, tokens or project data.
            $this->alerts->raise($type, $problem->title, 'A platform problem needs attention: '.Str::headline($problem->type->value).'.', ['problem_id' => $problem->id], $problem->fingerprint);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** The same fingerprint this many times within an hour becomes one "repeated error" problem. */
    private function detectRepeated(PlatformProblem $problem): void
    {
        if ($problem->type === PlatformProblemType::RepeatedError) {
            return;
        }
        $threshold = (int) config('seo.admin.repeated_error_threshold', 5);
        $key = 'admin.repeat.'.$problem->fingerprint;
        Cache::add($key, 0, 3600);
        $count = Cache::increment($key);
        if (is_int($count) && $count >= $threshold) {
            $this->record(PlatformProblemType::RepeatedError, 'Repeated error: '.$problem->title, 'repeat|'.$problem->fingerprint,
                ['original_problem_id' => $problem->id, 'count_last_hour' => $count], $problem->project_id, $problem->user_id, severity: 'critical');
        }
    }

    /** Removes anything that looks like a credential and shortens the text. */
    public function redact(string $text): string
    {
        $text = (string) preg_replace('/(password|passwd|secret|token|api[_-]?key|authorization|bearer)\s*[=:]\s*\S+/i', '$1=[redacted]', $text);
        $text = (string) preg_replace('/\b[A-Za-z0-9_\-]{32,}\b/', '[redacted]', $text);
        $text = (string) preg_replace('/(mysql|redis|https?):\/\/[^\s]*@[^\s]+/i', '[redacted-url]', $text);

        return mb_substr($text, 0, 300);
    }
}
