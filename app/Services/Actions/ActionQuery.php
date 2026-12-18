<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Models\Action;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one place that turns the Action Center's search, filters and sort into SQL. The page data (ActionExplorer) and the CSV export both use it,
 * so the list, the board and the export always agree. The project scope is always the first condition; nothing here can reach another project.
 */
class ActionQuery
{
    public const PER_PAGE = [10, 25, 50, 100];

    public const SORTS = ['priority', 'risk', 'status', 'title', 'created', 'page'];

    /**
     * Cleans raw input (query string). Unknown or malformed values are dropped, never trusted, so an old bookmark still opens.
     *
     * @param  array<string, mixed>  $in
     * @return array{q: string, status: string, risk: string, type: string, priority: string, assignee: string, days: int, sort: string, dir: string, page: int, per: int}
     */
    public static function clean(array $in): array
    {
        $s = fn (string $k, int $max = 200): string => is_scalar($in[$k] ?? null) ? mb_substr(trim((string) $in[$k]), 0, $max) : '';
        $pick = fn (string $k, array $allowed): string => in_array($s($k), $allowed, true) ? $s($k) : '';
        $assignee = $s('assignee', 12);
        $dir = $s('dir', 4);
        $sort = $pick('sort', self::SORTS) ?: 'priority';
        $per = (int) $s('per', 4);

        return [
            'q' => $s('q'),
            'status' => $pick('status', ActionStatus::values()),
            'risk' => $pick('risk', ['low', 'medium', 'high']),
            'type' => $pick('type', ActionType::values()),
            'priority' => $pick('priority', ['high', 'medium', 'low']),
            'assignee' => $assignee === 'none' || ctype_digit($assignee) ? $assignee : '',
            'days' => min(3650, max(0, (int) $s('days', 5))),
            'sort' => $sort,
            'dir' => in_array($dir, ['asc', 'desc'], true) ? $dir : (in_array($sort, ['title', 'page'], true) ? 'asc' : 'desc'),
            'page' => max(1, min(1000000, (int) $s('page', 8))),
            'per' => in_array($per, self::PER_PAGE, true) ? $per : 10,
        ];
    }

    /**
     * @param  array<string, mixed>  $f  cleaned filters
     * @return Builder<Action>
     */
    public static function filtered(int $projectId, array $f, bool $withStatus = true): Builder
    {
        $q = Action::query()->where('project_id', $projectId);
        if ($withStatus && ! empty($f['status'])) {
            $q->where('status', $f['status']);
        }
        foreach (['priority' => 'priority', 'type' => 'type', 'risk' => 'risk_level'] as $key => $column) {
            if (! empty($f[$key])) {
                $q->where($column, $f[$key]);
            }
        }
        if (! empty($f['assignee'])) {
            $f['assignee'] === 'none' ? $q->whereNull('assigned_to') : $q->where('assigned_to', (int) $f['assignee']);
        }
        if (! empty($f['days'])) {
            $q->where('created_at', '>=', now()->subDays((int) $f['days']));
        }
        if (! empty($f['q'])) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower((string) $f['q'])).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(title) LIKE ?', [$like])->orWhereRaw('LOWER(target_ref) LIKE ?', [$like])->orWhereRaw('LOWER(element) LIKE ?', [$like]));
        }

        return $q;
    }

    /**
     * @param  Builder<Action>  $q
     * @param  array<string, mixed>  $f
     * @return Builder<Action>
     */
    public static function sorted(Builder $q, array $f): Builder
    {
        $dir = ($f['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        match ($f['sort'] ?? 'priority') {
            'title' => $q->orderBy('title', $dir),
            'page' => $q->orderBy('target_ref', $dir),
            'created' => $q->orderBy('created_at', $dir),
            'risk' => $q->orderByRaw(self::rank('risk_level').' '.$dir),
            'status' => $q->orderByRaw(self::statusRank().' '.$dir),
            default => $q->orderByRaw(self::rank('priority').' '.$dir),
        };

        return $q->orderByDesc('id');
    }

    /** SQL expression: high 3, medium 2, low 1 (constant strings only; never user input). */
    public static function rank(string $column): string
    {
        return "CASE {$column} WHEN 'high' THEN 3 WHEN 'medium' THEN 2 ELSE 1 END";
    }

    private static function statusRank(): string
    {
        $order = ['recommended', 'pending_approval', 'approved', 'scheduled', 'executing', 'completed', 'failed', 'rejected'];

        return 'CASE status '.implode(' ', array_map(fn ($s, $i) => "WHEN '{$s}' THEN ".($i + 1), $order, array_keys($order))).' ELSE 9 END';
    }
}
