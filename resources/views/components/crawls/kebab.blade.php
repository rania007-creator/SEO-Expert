{{-- Row actions menu (three vertical dots). Menu is positioned with "fixed" so the table's scroll container never clips it.
     Usage: <x-crawls.kebab :label="__('Actions for crawl #1')"> <a role="menuitem" class="kebab-item">…</a> </x-crawls.kebab> --}}
@props(['label' => 'Actions'])
<div class="relative inline-block text-left" x-data="{
        open: false, top: 0, left: 0,
        toggle() {
            this.open = ! this.open;
            if (this.open) {
                const r = this.$refs.trigger.getBoundingClientRect();
                this.top = r.bottom + 4;
                this.left = Math.max(8, r.right - 208);
                this.$nextTick(() => this.$refs.menu.querySelector('[role=menuitem]')?.focus());
            }
        }
    }" @click.outside="open = false" @keydown.escape.window="open = false" @scroll.window="open = false" @resize.window="open = false">
    <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open" aria-haspopup="menu" aria-label="{{ $label }}"
            class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-muted transition hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
        <x-icon name="dots" class="h-5 w-5" />
    </button>
    <div x-ref="menu" x-show="open" x-cloak x-transition.opacity.duration.100ms role="menu" @click="open = false"
         class="fixed z-50 w-52 rounded-xl border border-line bg-surface py-1 shadow-lg"
         :style="`top: ${top}px; left: ${left}px`" style="display: none;">
        {{ $slot }}
    </div>
</div>
