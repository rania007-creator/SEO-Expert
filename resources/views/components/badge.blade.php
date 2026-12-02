{{-- Status badge. color: success | warning | danger | info | neutral --}}
@props(['color' => 'neutral'])
<span {{ $attributes->merge(['class' => 'badge badge-'.$color]) }}>{{ $slot }}</span>
