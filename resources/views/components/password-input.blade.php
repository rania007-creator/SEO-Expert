{{-- Password field with a show/hide toggle. --}}
<div x-data="{ show: false }" {{ $attributes->only('class')->merge(['class' => 'relative']) }}>
    <x-icon name="lock" class="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-muted" />
    <input :type="show ? 'text' : 'password'" {{ $attributes->except('class')->merge(['type' => 'password', 'class' => 'input input-with-icon pr-11']) }}>
    <button type="button" @click="show = !show" class="absolute right-2 top-1/2 -translate-y-1/2 rounded-md p-1.5 text-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
            :aria-label="show ? @js(__('Hide password')) : @js(__('Show password'))" :aria-pressed="show.toString()">
        <span x-show="!show"><x-icon name="eye" /></span>
        <span x-show="show" x-cloak><x-icon name="eye-off" /></span>
    </button>
</div>
