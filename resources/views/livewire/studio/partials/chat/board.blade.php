{{-- The agent's own list, in one line: where it is. A click shows the whole list. --}}
@php($board = $this->board)
<div wire:key="board" x-data="{ open: false }" class="overflow-hidden rounded-xl border border-zinc-200 bg-white text-xs dark:border-zinc-700 dark:bg-zinc-900">
    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="flex w-full min-w-0 cursor-pointer items-center gap-2 px-3 py-2 text-start transition hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
        <flux:icon.list-bullet variant="micro" class="size-3.5 shrink-0 text-zinc-400" />
        <span class="shrink-0 font-medium tabular-nums">{{ $board->done() }}/{{ count($board->tasks) }}</span>
        <span class="h-1 w-16 shrink-0 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
            <span class="block h-full rounded-full bg-emerald-500 transition-[width] duration-500" style="width: {{ round($board->done() / max(1, count($board->tasks)) * 100) }}%"></span>
        </span>
        <span class="min-w-0 truncate text-zinc-500">{{ $board->isComplete() ? __('All done') : $board->current() }}</span>
        <flux:icon.chevron-up variant="micro" class="ms-auto size-3.5 shrink-0 text-zinc-400 transition-transform" x-bind:class="open && 'rotate-180'" />
    </button>
    <div x-show="open" x-cloak class="max-h-60 overflow-auto border-t border-zinc-200 px-3 py-2 dark:border-zinc-700">
        <x-studio.todos :tasks="$board->tasks" />
    </div>
</div>
