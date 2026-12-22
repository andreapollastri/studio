@props(['call', 'id', 'details' => false, 'toolUseId' => ''])

{{-- One thing the agent did, in a line: what, on what, how it went. Its body (the diff, the terminal, the file) comes when it is opened. --}}
@php
    use App\Chat\ToolCall;

    $state = $call->state();
    $subject = $call->subject();
    $lines = $call->changedLines();
    $body = $call->hasBody();
    $error = $state === ToolCall::FAILED ? \Illuminate\Support\Str::limit((string) strtok($call->output(), "\n"), 220) : '';
@endphp

<div {{ $attributes->class('min-w-0 text-xs') }} wire:key="tool-{{ $id }}-{{ $state }}-{{ $details ? 'd' : 's' }}" x-data="toolRow({{ $id }}, @js($state), @js($details))" data-tool="{{ $call->tool }}" data-state="{{ $state }}">
    <div class="group/tool flex min-w-0 items-center gap-1 rounded-md pe-1 transition hover:bg-zinc-100 dark:hover:bg-zinc-800/70" x-bind:class="open && 'bg-zinc-100/70 dark:bg-zinc-800/50'">
        <button type="button" @if ($body) x-on:click="toggle()" x-bind:aria-expanded="open" @else disabled @endif class="flex min-w-0 flex-1 items-center gap-2 px-1.5 py-1 text-start enabled:cursor-pointer">
            @switch($state)
                @case(ToolCall::RUNNING) <flux:icon.loading class="size-3.5 shrink-0 text-sky-600" /> @break
                @case(ToolCall::ASKING) <flux:icon.hand-raised variant="micro" class="size-3.5 shrink-0 text-amber-600" /> @break
                @case(ToolCall::FAILED) <flux:icon.x-circle variant="micro" class="size-3.5 shrink-0 text-red-600" /> @break
                @case(ToolCall::DECLINED) <flux:icon.no-symbol variant="micro" class="size-3.5 shrink-0 text-amber-600" /> @break
                @case(ToolCall::STOPPED) <flux:icon.stop-circle variant="micro" class="size-3.5 shrink-0 text-zinc-400" /> @break
                @default <flux:icon :name="$call->icon()" variant="micro" @class(['size-3.5 shrink-0', 'text-sky-600' => $call->isBrowser(), 'text-zinc-400' => ! $call->isBrowser()]) />
            @endswitch
            <span class="shrink-0 font-medium text-zinc-700 dark:text-zinc-200">{{ $call->label() }}</span>
            @if ($call->purpose() !== '')
                <span class="min-w-0 truncate text-zinc-500" title="{{ $subject }}">{{ $call->purpose() }}</span>
            @elseif ($subject !== '')
                <span class="min-w-0 truncate font-mono text-zinc-500" title="{{ $subject }}">{{ $subject }}</span>
            @endif
            @if ($state === ToolCall::DONE)
                <x-studio.changed :added="$lines['added']" :removed="$lines['removed']" />
            @endif
            <span class="ms-auto shrink-0 ps-2 tabular-nums text-zinc-400">
                @switch($state)
                    @case(ToolCall::RUNNING)<span x-text="progress[@js($toolUseId)] ? `${progress[@js($toolUseId)]}s` : ''"></span>@break
                    @case(ToolCall::ASKING)<span class="text-amber-600">{{ __('waits for you') }}</span>@break
                    @case(ToolCall::FAILED)<span class="text-red-600">{{ __('error') }}</span>@break
                    @case(ToolCall::DECLINED)<span class="text-amber-600">{{ __('declined') }}</span>@break
                    @case(ToolCall::STOPPED){{ __('stopped') }}@break
                    @default{{ $call->outcome() }}
                @endswitch
            </span>
        </button>
        @if ($call->file() !== null)
            <button type="button" class="touch-reveal shrink-0 rounded p-0.5 text-zinc-400 opacity-0 transition hover:text-zinc-700 focus-visible:opacity-100 group-hover/tool:opacity-100 dark:hover:text-zinc-200" x-on:click="$dispatch('studio-open-file', { path: @js($call->file()) })" title="{{ __('Open in Files') }}" aria-label="{{ __('Open :file in Files', ['file' => $call->file()]) }}">
                <flux:icon.arrow-top-right-on-square variant="micro" class="size-3.5" />
            </button>
        @endif
        @if ($body)
            <button type="button" x-on:click="toggle()" class="shrink-0 cursor-pointer p-1 text-zinc-400" tabindex="-1" aria-hidden="true" data-row-toggle>
                <flux:icon.chevron-right variant="micro" class="size-3.5 transition-transform" x-bind:class="open && 'rotate-90'" />
            </button>
        @endif
    </div>

    @if ($error !== '')
        <div x-show="! open" class="truncate ps-7 pe-2 font-mono text-[11px] text-red-600/90 dark:text-red-400" title="{{ $error }}">{{ $error }}</div>
    @elseif ($state === ToolCall::DECLINED && $call->refusedBecause() !== '')
        <div class="ps-7 pe-2 text-zinc-500">{{ __('You said:') }} {{ $call->refusedBecause() }}</div>
    @endif

    @if ($body)
        <div x-show="open" x-cloak class="mt-1 mb-2 overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" wire:ignore>
            <div x-ref="body" x-html="body"></div>
            <div x-show="body === '' && ! failed" class="px-3 py-2 text-zinc-400">{{ __('Loading…') }}</div>
            <button type="button" x-show="failed" x-cloak x-on:click="load()" class="px-3 py-2 text-red-600">{{ __('Not loaded: try again') }}</button>
        </div>
    @endif
</div>
