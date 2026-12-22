@props(['turn'])

{{-- The end of a turn: what it took and what it changed --}}
@php($files = $turn['files'])
<div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] text-zinc-400" data-turn>
    <span class="tabular-nums">{{ \App\Chat\ToolCall::duration($turn['seconds']) }}</span>
    @if ($turn['tools'] > 0)
        <span>· {{ trans_choice(':count step|:count steps', $turn['tools']) }}</span>
    @endif
    @if ($files !== [])
        <button type="button" class="flex cursor-pointer items-center gap-1.5 rounded-md border border-zinc-200 px-1.5 py-0.5 text-zinc-500 transition hover:border-zinc-300 hover:text-zinc-800 dark:border-zinc-700 dark:hover:border-zinc-500 dark:hover:text-zinc-200" x-on:click="$dispatch('studio-open-changes')" title="{{ implode("\n", array_slice(array_keys($files), 0, 20)) }}">
            <flux:icon.document-duplicate variant="micro" class="size-3" />
            {{ trans_choice(':count file changed|:count files changed', count($files)) }}
            <x-studio.changed :added="array_sum(array_column($files, 'added'))" :removed="array_sum(array_column($files, 'removed'))" />
        </button>
    @endif
</div>
