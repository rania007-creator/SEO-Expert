<?php

declare(strict_types=1);

namespace App\Http\Requests\Projects;

use App\Models\Project;

class UpdateProjectRequest extends StoreProjectRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('administer', $this->route('project'));
    }

    protected function ownerId(): int
    {
        /** @var Project $project */
        $project = $this->route('project');

        return $project->owner_id;
    }

    protected function ignoreProjectId(): ?int
    {
        return $this->route('project')->id;
    }
}
