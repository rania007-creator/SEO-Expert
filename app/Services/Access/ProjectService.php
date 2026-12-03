<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\DomainNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProjectService
{
    public function __construct(private AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data  validated data incl. website */
    public function create(User $owner, array $data): Project
    {
        $site = DomainNormalizer::normalize($data['website']);

        return DB::transaction(function () use ($owner, $data, $site) {
            $project = new Project(array_merge($this->attributes($data), $site));
            $project->owner_id = $owner->id;
            $project->verification_token = Str::random(40);
            $project->status = ProjectStatus::Active;
            $project->save();

            ProjectUser::create(['project_id' => $project->id, 'user_id' => $owner->id, 'role' => Role::Owner->value]);

            $this->audit->log('project.created', $project, [], [
                'name' => $project->name, 'domain' => $project->domain,
            ], subject: $project);

            return $project;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Project $project, array $data): Project
    {
        $site = DomainNormalizer::normalize($data['website']);
        $before = $project->only(['name', 'domain', 'base_url', 'business_type', 'industry', 'country', 'language']);
        $before['business_type'] = $project->business_type->value;

        $project->fill(array_merge($this->attributes($data), $site));

        if (isset($data['auto_recrawl'])) {
            $project->settings = array_merge($project->settings ?? [], ['auto_recrawl' => $data['auto_recrawl']]);
        }

        if ($project->isDirty('domain')) {
            // A different domain must be verified again.
            $project->verified_at = null;
            $project->verification_method = null;
            $project->verification_token = Str::random(40);
            $project->status = ProjectStatus::Active;
        }

        $project->save();

        $after = $project->only(array_keys($before));
        $after['business_type'] = $project->business_type->value;
        $this->audit->log('project.updated', $project, array_diff_assoc_safe($before, $after), array_diff_assoc_safe($after, $before), subject: $project);

        return $project;
    }

    public function delete(Project $project): void
    {
        $this->audit->log('project.deleted', $project, ['name' => $project->name, 'domain' => $project->domain], subject: $project);
        $project->delete();
    }

    /** @return array<string, mixed> */
    private function attributes(array $data): array
    {
        $attributes = collect($data)->only(['name', 'business_type', 'industry', 'country', 'language'])->all();
        if (isset($attributes['country'])) {
            $attributes['country'] = strtoupper($attributes['country']);
        }
        $attributes['language'] = $attributes['language'] ?? 'en';

        return $attributes;
    }
}
