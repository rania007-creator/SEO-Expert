@php
    $switcherProjects = \App\Models\Project::query()->visibleTo(auth()->user())->orderBy('name')->limit(50)->get(['projects.id', 'projects.name']);
    $currentId = session(\App\Http\Middleware\SetCurrentProject::SESSION_KEY);
@endphp
@if ($switcherProjects->isEmpty())
    <span class="text-sm text-muted">{{ __('No project selected') }}</span>
@else
    <div x-data @change="if ($event.target.value) window.location = $event.target.value" class="relative">
        <label for="project-switcher" class="sr-only">{{ __('Switch project') }}</label>
        <x-icon name="folder" class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-muted" />
        <select id="project-switcher" class="input input-with-icon w-44 truncate py-2 pr-9 sm:w-64">
            <option value="{{ route('projects.index') }}">{{ __('All projects') }}</option>
            @foreach ($switcherProjects as $p)
                <option value="{{ route('projects.show', $p) }}" @selected($currentId == $p->id)>{{ $p->name }}</option>
            @endforeach
        </select>
    </div>
@endif
