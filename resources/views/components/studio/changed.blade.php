@props(['added' => 0, 'removed' => 0])

@if ($added > 0 || $removed > 0)
    <span {{ $attributes->class('shrink-0 font-mono tabular-nums') }}>@if ($added > 0)<span class="text-emerald-600 dark:text-emerald-400">+{{ $added }}</span>@endif @if ($removed > 0)<span class="text-red-600 dark:text-red-400">−{{ $removed }}</span>@endif</span>
@endif
