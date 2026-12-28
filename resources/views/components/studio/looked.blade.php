@props(['calls', 'details' => false])

{{-- Several looks in a row (files read, searches) in one line: what it opened, one by one, is under it --}}
@php
    $running = collect($calls)->contains(fn (array $entry) => $entry['call']->state() === \App\Chat\ToolCall::RUNNING);
    $reads = collect($calls)->filter(fn (array $entry) => $entry['call']->tool === 'Read');
    $files = $reads->map(fn (array $entry) => $entry['call']->subject())->unique()->count();
    $commands = collect($calls)->filter(fn (array $entry) => $entry['call']->tool === 'Bash')->count();
    $searches = count($calls) - $reads->count() - $commands;
    $first = $calls[0]['id'];
    $said = implode(' · ', array_filter([
        $files > 0 ? trans_choice(':count file read|:count files read', $files) : null,
        $searches > 0 ? trans_choice(':count search|:count searches', $searches) : null,
        $commands > 0 ? trans_choice(':count command|:count commands', $commands) : null,
    ]));
@endphp

<div class="min-w-0 text-xs" x-data="{ open: @js($details) }" wire:key="looked-{{ $first }}-{{ $details ? 'd' : 's' }}">
    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="flex w-full min-w-0 cursor-pointer items-center gap-2 rounded-md px-1.5 py-1 text-start transition hover:bg-zinc-100 dark:hover:bg-zinc-800/70">
        @if ($running)
            <flux:icon.loading class="size-3.5 shrink-0 text-sky-600" />
        @else
            <flux:icon.magnifying-glass variant="micro" class="size-3.5 shrink-0 text-zinc-400" />
        @endif
        <span class="shrink-0 font-medium text-zinc-700 dark:text-zinc-200">{{ $running ? __('Looking around') : __('Looked around') }}</span>
        <span class="min-w-0 truncate text-zinc-500">{{ $said }}@if ($running)<span class="font-mono"> · {{ end($calls)['call']->subject() }}</span>@endif</span>
        <flux:icon.chevron-right variant="micro" class="ms-auto size-3.5 shrink-0 text-zinc-400 transition-transform" x-bind:class="open && 'rotate-90'" />
    </button>
    <div x-show="open" @unless ($details) x-cloak @endunless class="ms-3 border-s border-zinc-200 ps-2 dark:border-zinc-700">
        @foreach ($calls as $entry)
            <x-studio.tool :call="$entry['call']" :id="$entry['id']" :tool-use-id="$entry['toolUseId']" :details="$details" />
        @endforeach
    </div>
</div>
