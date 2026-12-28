{{--
    One figure over time: what it is now, its highest, and the line in between. The pointer (or the
    arrow keys) reads any point of it; the figures under the charts are the same for who cannot see them.
--}}
@props(['series', 'label', 'unit' => ''])
@php($figure = fn (?float $value): string => $value === null ? '—' : \Illuminate\Support\Number::format($value, maxPrecision: $value < 10 ? 2 : ($value < 100 ? 1 : 0)).$unit)
@php($plot = $series->plot())
@php($end = $plot === [] ? null : $plot[count($plot) - 1])
<div
    {{ $attributes->class('min-w-0 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700') }}
    x-data="{
        at: null,
        points: {{ Js::from(array_map(fn (array $point) => [$point['x'], $point['y'], $point['ts'], $figure($point['value'])], $plot)) }},
        read(event) {
            const box = this.$refs.plot.getBoundingClientRect()
            const x = (event.clientX - box.left) / box.width * 100
            this.at = this.points.reduce((near, point, index) => Math.abs(point[0] - x) < Math.abs(this.points[near][0] - x) ? index : near, 0)
        },
        step(by) { this.at = Math.min(this.points.length - 1, Math.max(0, (this.at ?? this.points.length) + by)) },
        when(point) { return new Date(point[2] * 1000).toLocaleString([], { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }) },
    }"
>
    <div class="flex items-baseline justify-between gap-2 text-xs text-zinc-500">
        <span class="truncate">{{ $label }}</span>
        @if ($plot !== [])<span class="shrink-0 tabular-nums">{{ __('highest :figure', ['figure' => $figure($series->peak())]) }}</span>@endif
    </div>
    <div class="mt-0.5 flex h-7 items-baseline gap-2">
        <span class="text-lg font-semibold tabular-nums" x-text="at === null ? {{ Js::from($figure($series->last())) }} : points[at][3]">{{ $figure($series->last()) }}</span>
        <span class="truncate text-xs text-zinc-500" x-show="at !== null" x-cloak x-text="at === null ? '' : when(points[at])"></span>
    </div>
    @if ($plot === [])
        <div class="mt-2 flex h-12 items-center text-xs text-zinc-500">{{ __('Nothing recorded.') }}</div>
    @else
        <div
            x-ref="plot"
            class="relative mt-2 h-12 cursor-crosshair touch-pan-y text-sky-600 outline-offset-4 dark:text-sky-400"
            role="img" tabindex="0"
            aria-label="{{ __(':label: now :now, on average :average, highest :peak', ['label' => $label, 'now' => $figure($series->last()), 'average' => $figure($series->average()), 'peak' => $figure($series->peak())]) }}"
            x-on:pointermove="read($event)" x-on:pointerdown="read($event)" x-on:pointerleave="at = null" x-on:blur="at = null"
            x-on:keydown.left.prevent="step(-1)" x-on:keydown.right.prevent="step(1)" x-on:keydown.escape="at = null"
        >
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="size-full overflow-visible" aria-hidden="true">
                <path d="{{ $series->area() }}" fill="currentColor" fill-opacity="0.1" />
                <path d="{{ $series->line() }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
            </svg>
            <div class="absolute inset-y-0 w-px bg-zinc-300 dark:bg-zinc-600" x-show="at !== null" x-cloak x-bind:style="at === null ? '' : `left: ${points[at][0]}%`"></div>
            <div
                class="absolute size-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-current ring-2 ring-white dark:ring-zinc-900"
                style="left: {{ $end['x'] }}%; top: {{ $end['y'] }}%"
                x-bind:style="`left: ${points[at ?? points.length - 1][0]}%; top: ${points[at ?? points.length - 1][1]}%`"
            ></div>
        </div>
    @endif
</div>
