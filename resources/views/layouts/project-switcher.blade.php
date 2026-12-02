@php
    $switcherProjects = \App\Models\Project::query()->visibleTo(auth()->user())->orderBy('name')->limit(50)->get(['projects.id', 'projects.name']);
    $currentId = session(\App\Http\Middleware\SetCurrentProject::SESSION_KEY);
@endphp
@if ($switcherProjects->isEmpty())
    <span class="text-sm text-gray-500">{{ __('No project selected') }}</span>
@else
    <div x-data @change="if ($event.target.value) window.location = $event.target.value">
        <label for="project-switcher" class="sr-only">{{ __('Switch project') }}</label>
        <select id="project-switcher" class="text-sm border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            <option value="{{ route('projects.index') }}">{{ __('All projects') }}</option>
            @foreach ($switcherProjects as $p)
                <option value="{{ route('projects.show', $p) }}" @selected($currentId == $p->id)>{{ $p->name }}</option>
            @endforeach
        </select>
    </div>
@endif
