{{-- Chart.js canvas. `config` is an Alpine expression returning {labels, datasets, axes}; the chart redraws when it (or the theme) changes.
     The Chart instance is kept on the element, not in Alpine state, because Alpine's reactive proxies break Chart.js. --}}
@props(['label', 'height' => 'h-72', 'config'])
<div {{ $attributes->merge(['class' => 'relative '.$height]) }} role="img" aria-label="{{ $label }}">
    <canvas x-data x-init="window.googleChartsReady.then(() => { $el._gc = window.GoogleCharts.draw($el, {{ $config }}); })"
            x-effect="const cfg = {{ $config }}; const dark = $store.theme.dark; if ($el._gc) { $nextTick(() => window.GoogleCharts.update($el._gc, cfg)); }"></canvas>
</div>
