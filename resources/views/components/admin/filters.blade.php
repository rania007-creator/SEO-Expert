{{-- Filter box of an administration list. Any change submits by itself (one request, after a short pause, however fast the
     values change); Reset clears every filter. Fields go in a 2-row responsive grid and carry a visible label. --}}
@props(['reset', 'active' => false, 'cols' => 'sm:grid-cols-2 lg:grid-cols-4'])
<div class="card p-4 sm:p-5" x-data="{ t: null, queue() { clearTimeout(this.t); this.t = setTimeout(() => { try { sessionStorage.setItem('adminFocus', document.activeElement?.id || ''); } catch (e) {} this.$refs.form.requestSubmit(); }, 450); } }">
    <form x-ref="form" method="GET" action="{{ url()->current() }}" role="search" @input="queue()" @change="queue()" @submit="clearTimeout(t)">
        <div {{ $attributes->merge(['class' => 'grid gap-4 '.$cols]) }}>{{ $slot }}</div>
        <div class="mt-4 flex justify-end">
            <a href="{{ $reset }}" class="btn-secondary @unless ($active) opacity-60 @endunless"><x-icon name="reset" class="h-4 w-4" />{{ __('Reset filters') }}</a>
        </div>
    </form>
</div>
