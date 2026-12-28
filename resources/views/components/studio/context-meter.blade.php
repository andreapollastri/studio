@props(['usage', 'canCompact' => false, 'breaksDown' => false])

{{-- How full the agent's memory of this conversation is; opened, what fills it (Chat::contextUsage) --}}
@php
    $percent = $usage['percent'];
    $short = fn (int $tokens) => \Illuminate\Support\Number::abbreviate($tokens, maxPrecision: 1);
    $colour = $percent >= 90 ? 'text-red-500' : ($percent >= 70 ? 'text-amber-500' : 'text-zinc-500 dark:text-zinc-400');
@endphp
<div
    class="relative"
    x-data="{
        shown: false,
        usage: null,
        loading: false,
        async toggle() {
            this.shown = ! this.shown;
            if (! this.shown || ! {{ $breaksDown ? 'true' : 'false' }}) return;
            this.loading = true;
            try { this.usage = await $wire.contextUsage(); } catch { this.usage = null; }
            this.loading = false;
        },
        short(tokens) { return tokens >= 1e6 ? `${+(tokens / 1e6).toFixed(1)}M` : tokens >= 1e3 ? `${+(tokens / 1e3).toFixed(1)}K` : `${tokens}`; },
    }"
    x-on:click.outside="shown = false"
    x-on:keydown.escape.stop="shown = false"
>
    <button type="button" x-on:click="toggle()" x-bind:aria-expanded="shown" class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-lg px-1.5 text-xs text-zinc-500 transition hover:bg-zinc-100 dark:hover:bg-zinc-800" title="{{ __('Context: :used of :window tokens', ['used' => $short($usage['tokens']), 'window' => $short($usage['window'])]) }}">
        <svg viewBox="0 0 20 20" class="size-4 -rotate-90 {{ $colour }}" aria-hidden="true">
            <circle cx="10" cy="10" r="7.5" fill="none" stroke="currentColor" stroke-width="2.5" class="opacity-20" />
            <circle cx="10" cy="10" r="7.5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="{{ round(max(1, $percent) / 100 * 47.12, 2) }} 47.12" />
        </svg>
        <span class="tabular-nums">{{ $percent }}%</span>
    </button>
    <div x-show="shown" x-cloak x-transition.opacity.duration.100ms class="absolute bottom-full end-0 z-20 mb-2 w-72 rounded-xl border border-zinc-200 bg-white p-3 text-xs shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex items-baseline justify-between gap-2">
            <span class="font-medium">{{ __('Context') }}</span>
            <span class="tabular-nums text-zinc-500">{{ $short($usage['tokens']) }} / {{ $short($usage['window']) }}</span>
        </div>
        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
            <div @class(['h-full rounded-full', 'bg-red-500' => $percent >= 90, 'bg-amber-500' => $percent >= 70 && $percent < 90, 'bg-zinc-500' => $percent < 70]) style="width: {{ $percent }}%"></div>
        </div>
        @if ($breaksDown)
            <div class="mt-2 space-y-1">
                <div x-show="loading" class="text-zinc-400">{{ __('Asking the agent…') }}</div>
                <div x-show="usage?.error" x-text="usage?.error" class="text-zinc-500"></div>
                <template x-for="row in usage?.categories ?? []" :key="row.name">
                    <div class="flex justify-between gap-2"><span class="truncate text-zinc-500" x-text="row.name"></span><span class="tabular-nums" x-text="short(row.tokens)"></span></div>
                </template>
            </div>
        @endif
        <div class="mt-2 text-zinc-500">{{ __('When it is full, the agent summarises the conversation and goes on.') }}</div>
        @if ($canCompact)
            <flux:button size="xs" class="mt-2 w-full" icon="arrows-pointing-in" wire:click="compact" x-on:click="shown = false">{{ __('Summarise it now') }}</flux:button>
        @endif
    </div>
</div>
