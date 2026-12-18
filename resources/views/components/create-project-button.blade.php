{{--
    "Create Project" header action, shared by the Dashboard and Projects pages so both stay identical.
    Shown to every user who may own projects (everyone except the Super Admin, who manages the platform instead).
    It is deliberately NOT hidden when the plan's project limit is reached: the existing create/store routes enforce the limit
    and answer with the plan-limit message, which is clearer than a button that silently vanishes.
--}}
@unless (auth()->user()?->is_super_admin)
    <a href="{{ route('projects.create') }}" class="btn-primary"><x-icon name="plus" class="h-5 w-5" />{{ __('Create Project') }}</a>
@endunless
