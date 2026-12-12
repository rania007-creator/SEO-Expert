{{-- Marks a control whose backend does not exist yet (Module 5 is frontend-only for now). Remove the tag when the control is wired. --}}
@props(['what' => null])
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-md border border-dashed border-warning px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-warning', 'title' => $what ?? __('Not connected to the backend yet')]) }}>{{ __('Not wired') }}</span>
