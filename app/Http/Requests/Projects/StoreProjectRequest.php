<?php

declare(strict_types=1);

namespace App\Http\Requests\Projects;

use App\Enums\BusinessType;
use App\Models\Project;
use App\Services\Access\PlanLimits;
use App\Support\DomainNormalizer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Project::class);
    }

    /** A plan limit is explained instead of showing a bare 403 (Module A1). */
    protected function failedAuthorization(): void
    {
        $message = app(PlanLimits::class)->denialMessage($this->user(), 'projects');
        if ($message !== null) {
            throw new HttpResponseException(redirect()->route('projects.index')->with('error', $message));
        }

        parent::failedAuthorization();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'website' => ['required', 'string', 'max:255', $this->websiteRule()],
            'business_type' => ['required', Rule::enum(BusinessType::class)],
            'industry' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'language' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})?$/'],
        ];
    }

    protected function ownerId(): int
    {
        return $this->user()->id;
    }

    protected function ignoreProjectId(): ?int
    {
        return null;
    }

    protected function websiteRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            try {
                $site = DomainNormalizer::normalize((string) $value);
            } catch (InvalidArgumentException $e) {
                $fail($e->getMessage());

                return;
            }

            $exists = Project::query()
                ->where('owner_id', $this->ownerId())
                ->where('domain', $site['domain'])
                ->when($this->ignoreProjectId(), fn ($q, $id) => $q->where('id', '!=', $id))
                ->exists();

            if ($exists) {
                $fail('A project for this website already exists.');
            }
        };
    }
}
