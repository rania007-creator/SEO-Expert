<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\InternalLinkSuggestion;
use App\Models\Issue;
use App\Models\Page;
use App\Models\Project;
use App\Models\Recommendation;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Turns Module 8 advice into Action Center actions (guide M9.3). Idempotent: the same recommendation, type and page never creates a second
 * action. The risk comes from `config('seo.actions.risk')`, never from the AI. A recommendation without a ready value (rule-based advice has none)
 * stays `recommended` until a person writes the value; a manual task never needs one.
 */
class ActionFactory
{
    /** Audit rule code => the action type that fixes it. Rules that need judgement are manual tasks. */
    private const RULE_TYPES = [
        'TITLE_MISSING' => 'meta_title_update', 'TITLE_DUPLICATE' => 'meta_title_update', 'TITLE_TOO_SHORT' => 'meta_title_update', 'TITLE_TOO_LONG' => 'meta_title_update',
        'TARGET_KEYWORD_MISSING_IN_TITLE' => 'meta_title_update',
        'META_MISSING' => 'meta_description_update', 'META_DUPLICATE' => 'meta_description_update', 'META_TOO_SHORT' => 'meta_description_update', 'META_TOO_LONG' => 'meta_description_update',
        'H1_MISSING' => 'heading_update', 'H1_MULTIPLE' => 'heading_update',
        'IMG_ALT_MISSING' => 'image_alt_update',
        'CANONICAL_MISSING' => 'canonical_update', 'CANONICAL_TO_OTHER_URL' => 'canonical_update', 'CANONICAL_TARGET_BROKEN' => 'canonical_update',
        'ORPHAN_PAGE' => 'internal_link_add', 'LOW_INTERNAL_LINKS' => 'internal_link_add',
        'HTTP_4XX' => 'redirect_create', 'BROKEN_INTERNAL_LINK' => 'redirect_create',
    ];

    private const ELEMENTS = [
        'meta_title_update' => '<title>', 'meta_description_update' => '<meta name="description">', 'heading_update' => 'First <h1>', 'image_alt_update' => 'Image alt text',
        'canonical_update' => '<link rel="canonical">', 'internal_link_add' => 'Page body', 'redirect_create' => 'Redirect rule', 'url_slug_change' => 'Page address',
        'page_delete' => 'Whole page', 'content_update' => 'Page body', 'manual_task' => 'Manual task',
    ];

    /** Types whose live value can be read from the page (stale check, baseline). */
    public const READABLE = [ActionType::MetaTitleUpdate, ActionType::MetaDescriptionUpdate, ActionType::HeadingUpdate, ActionType::CanonicalUpdate];

    public function __construct(private ActionWorkflow $workflow, private ProposedValues $proposals) {}

    /** Creates the action of a recommendation, or returns the one that already exists. Dismissed recommendations create nothing. */
    public function fromRecommendation(Recommendation $rec, ?User $by = null): ?Action
    {
        if ($rec->status === 'dismissed') {
            return null;
        }
        $issue = $rec->issue_id ? Issue::query()->where('project_id', $rec->project_id)->find($rec->issue_id) : null;
        $type = $this->typeOf($rec, $issue);
        $key = sha1($rec->id.'|'.$type->value.'|'.(string) $rec->url);
        $existing = Action::query()->where('idempotency_key', $key)->first();
        if ($existing !== null) {
            return $existing;
        }
        $project = Project::query()->findOrFail($rec->project_id);
        $page = $rec->page_id ? Page::query()->where('project_id', $project->id)->find($rec->page_id) : null;
        $value = $type === ActionType::ManualTask ? null : $this->clean($rec->suggested_value);
        $source = $value !== null ? ($rec->origin === 'ai' ? 'ai' : 'rule') : null;
        $note = $value !== null ? ($rec->origin === 'ai' ? __('Suggested by the AI. Review it before approving.') : null) : null;
        if ($value === null) {
            // No AI value (no key, or the model gave none): try a safe rule-based proposal from the crawled page; otherwise say why there is none.
            $made = $this->proposals->for($type, $issue?->rule_code, $page, $project);
            $value = $made['value'];
            $source = $value !== null ? 'rule' : null;
            $note = $made['note'];
        }

        try {
            $action = $this->workflow->create([
                'project_id' => $project->id, 'recommendation_id' => $rec->id, 'page_id' => $page?->id, 'type' => $type->value, 'risk_level' => $this->risk($type),
                'priority' => in_array($rec->priority, ['high', 'medium', 'low'], true) ? $rec->priority : 'medium', 'title' => mb_substr($rec->title, 0, 255),
                'target_ref' => $rec->url ?: null, 'element' => self::ELEMENTS[$type->value], 'current_value' => $this->currentValue($type, $page),
                'current_known' => $page !== null && in_array($type, self::READABLE, true), 'detected_at' => $issue->first_seen_at ?? now(),
                'proposed_value' => $value, 'value_source' => $source, 'value_note' => $note, 'is_ai' => $source === 'ai', 'reason' => trim($rec->problem."\n".$rec->why),
                'evidence' => $rec->evidence, 'idempotency_key' => $key,
            ], $by);
        } catch (UniqueConstraintViolationException) {
            return Action::query()->where('idempotency_key', $key)->firstOrFail();   // a parallel run created it first
        }
        // A ready value moves it on to the approval queue. Without one (or for a manual task) it waits as "recommended".
        if ($type !== ActionType::ManualTask && $value !== null && ValueRules::check($type, $value) === null) {
            $this->workflow->transition($action, ActionStatus::PendingApproval, null, __('Sent for approval automatically: the proposed value is ready.'));
        }

        return $action;
    }

    /** An accepted internal-link idea becomes an `internal_link_add` action (guide M8.8). */
    public function fromLinkSuggestion(InternalLinkSuggestion $link, ?User $by = null): Action
    {
        $key = sha1('link|'.$link->id.'|internal_link_add|'.$link->source_url);
        $existing = Action::query()->where('idempotency_key', $key)->first();
        if ($existing !== null) {
            return $existing;
        }
        $proposed = '<a href="'.e($link->target_url).'">'.e($link->anchor).'</a>';
        $action = $this->workflow->create([
            'project_id' => $link->project_id, 'type' => ActionType::InternalLinkAdd->value, 'risk_level' => $this->risk(ActionType::InternalLinkAdd), 'priority' => 'medium',
            'title' => mb_substr('Add a link to '.($link->target_title ?: $link->target_url), 0, 255), 'target_ref' => $link->source_url, 'element' => self::ELEMENTS['internal_link_add'],
            'current_value' => null, 'current_known' => false, 'proposed_value' => $proposed, 'value_source' => 'rule', 'value_note' => __('Built from an internal-link idea you accepted in the AI Assistant. Check that the anchor fits the sentence.'), 'is_ai' => false, 'reason' => $link->reason, 'evidence' => ['Internal link suggestion (AI Assistant): relevance '.$link->relevance.'%'],
            'idempotency_key' => $key,
        ], $by);
        $this->workflow->transition($action, ActionStatus::PendingApproval, null, __('Sent for approval automatically: the proposed value is ready.'));

        return $action;
    }

    /** Creates the missing actions of every open recommendation of a project (also used for recommendations written before the Action Center existed). */
    public function syncProject(Project $project, ?User $by = null): int
    {
        $created = 0;
        Recommendation::query()->where('project_id', $project->id)->whereIn('status', ['new', 'accepted'])->orderBy('id')->each(function (Recommendation $rec) use (&$created, $by) {
            $before = Action::query()->where('recommendation_id', $rec->id)->exists();
            if ($this->fromRecommendation($rec, $by) !== null && ! $before) {
                $created++;
            }
        });

        return $created;
    }

    public function risk(ActionType $type): string
    {
        return (string) (config('seo.actions.risk')[$type->value] ?? 'high');
    }

    private function typeOf(Recommendation $rec, ?Issue $issue): ActionType
    {
        $given = $rec->action_type ? ActionType::tryFrom((string) $rec->action_type) : null;
        if ($given !== null) {
            return $given;
        }

        return ActionType::tryFrom(self::RULE_TYPES[(string) $issue?->rule_code] ?? '') ?? ActionType::ManualTask;
    }

    private function currentValue(ActionType $type, ?Page $page): ?string
    {
        if ($page === null) {
            return null;
        }

        return match ($type) {
            ActionType::MetaTitleUpdate => $page->title, ActionType::MetaDescriptionUpdate => $page->meta_description, ActionType::HeadingUpdate => ($page->h1[0] ?? null),
            ActionType::CanonicalUpdate => $page->canonical_url, ActionType::RedirectCreate => $page->url.' answers '.($page->status_code ?? 'no response'), default => null,
        };
    }

    private function clean(?string $v): ?string
    {
        $v = trim(strip_tags((string) $v, '<a>'));

        return $v === '' ? null : $v;
    }
}
