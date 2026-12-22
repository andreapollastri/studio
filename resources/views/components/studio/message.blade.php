@props(['message', 'call' => null, 'result' => null, 'showTools' => false, 'conversation' => null, 'canChat' => false])

@php
    use App\Models\Message;

    $action = 'touch-reveal flex items-center gap-1 rounded p-1 text-zinc-400 opacity-0 transition hover:bg-zinc-100 hover:text-zinc-700 focus-visible:opacity-100 group-hover/message:opacity-100 dark:hover:bg-zinc-800 dark:hover:text-zinc-200';
@endphp

@if ($message->kind === Message::KIND_TOOL_RESULT)
    {{-- folded under its tool call --}}
@elseif ($message->isFromUser())
    <div class="group/message flex flex-col items-end gap-1">
        @if ($message->attachments() !== [])
            <div class="flex max-w-[85%] flex-wrap justify-end gap-2">
                @foreach ($message->attachments() as $file)
                    <x-studio.attachment :file="$file" :conversation="$conversation" />
                @endforeach
            </div>
        @endif
        <div class="max-w-[85%] whitespace-pre-wrap break-words rounded-2xl rounded-br-sm bg-zinc-900 px-4 py-2 text-sm text-white dark:bg-zinc-100 dark:text-zinc-900" data-said>{{ $message->content }}</div>
        <div class="-mt-0.5 flex items-center gap-0.5 text-[11px]">
            @if ($message->payload['steered'] ?? false)
                <span class="pe-1 text-zinc-400" title="{{ __('Sent while the agent was working: it read it at its next step') }}">{{ __('added to the turn') }}</span>
            @endif
            <button type="button" x-data="copyMessage({{ $message->id }})" x-on:click="copy()" class="{{ $action }}" title="{{ __('Copy') }}" aria-label="{{ __('Copy') }}">
                <flux:icon.clipboard-document variant="micro" class="size-3.5" x-show="! copied" />
                <flux:icon.check variant="micro" class="size-3.5 text-emerald-600" x-show="copied" x-cloak />
            </button>
            @if ($canChat)
                <button type="button" x-on:click="$dispatch('chat-write', { text: $el.closest('.group\\/message').querySelector('[data-said]').textContent })" class="{{ $action }}" title="{{ __('Write it again') }}" aria-label="{{ __('Write it again') }}">
                    <flux:icon.pencil variant="micro" class="size-3.5" />
                </button>
                @if (filled($message->agent_uuid) && $conversation?->runsOn() === \App\Agents\Agent::Claude && ! $conversation->isBusy())
                    <button type="button" wire:click="askRewind({{ $message->id }})" class="{{ $action }}" title="{{ __('Restore the files to before this message') }}" aria-label="{{ __('Restore the files to before this message') }}">
                        <flux:icon.arrow-uturn-left variant="micro" class="size-3.5" />
                    </button>
                @endif
            @endif
        </div>
    </div>
@elseif ($message->kind === Message::KIND_TEXT)
    <div class="group/message">
        <x-studio.prose :text="$message->content" />
        <div class="mt-0.5 -ms-1 flex">
            <button type="button" x-data="copyMessage({{ $message->id }})" x-on:click="copy()" class="{{ $action }}" title="{{ __('Copy as Markdown') }}" aria-label="{{ __('Copy as Markdown') }}">
                <flux:icon.clipboard-document variant="micro" class="size-3.5" x-show="! copied" />
                <flux:icon.check variant="micro" class="size-3.5 text-emerald-600" x-show="copied" x-cloak />
            </button>
        </div>
    </div>
@elseif ($message->kind === Message::KIND_THINKING)
    @php($thought = (int) round(($message->payload['duration_ms'] ?? 0) / 1000))
    <details class="group/thought text-xs text-zinc-500" @if ($showTools) open @endif>
        <summary class="flex cursor-pointer select-none list-none items-center gap-2 rounded-md px-1.5 py-1 transition hover:bg-zinc-100 dark:hover:bg-zinc-800/70 [&::-webkit-details-marker]:hidden">
            <flux:icon.light-bulb variant="micro" class="size-3.5 shrink-0 text-zinc-400" />
            <span class="font-medium">{{ $thought >= 1 ? __('Thought for :time', ['time' => \App\Chat\ToolCall::duration($thought)]) : __('Reasoning') }}</span>
            <flux:icon.chevron-right variant="micro" class="ms-auto size-3.5 text-zinc-400 transition-transform group-open/thought:rotate-90" />
        </summary>
        <div class="ms-3 mt-1 whitespace-pre-wrap border-s border-zinc-200 ps-3 dark:border-zinc-700">{{ $message->content }}</div>
    </details>
@elseif ($message->kind === Message::KIND_TOOL_USE && $call !== null)
    <div>
        <x-studio.tool :call="$call" :id="$message->id" :tool-use-id="$message->tool_use_id" :details="$showTools" />
        {{-- screenshots stay in sight: they are the proof of what the agent looked at --}}
        <x-studio.shots :images="$result?->images($conversation) ?? []" class="ps-7" />
    </div>
@elseif ($message->kind === Message::KIND_NOTICE)
    @php($level = $message->payload['level'] ?? 'info')
    @if (in_array($level, ['compact', 'restored'], true))
        {{-- a mark across the conversation: from here on, something is not as before --}}
        <div class="flex items-center gap-3 py-1 text-[11px] text-zinc-400" role="separator">
            <span class="h-px flex-1 bg-zinc-200 dark:bg-zinc-700"></span>
            <flux:icon :name="$level === 'compact' ? 'arrows-pointing-in' : 'arrow-uturn-left'" variant="micro" class="size-3.5" />
            <span class="min-w-0 text-center" @if ($level === 'restored') title="{{ implode("\n", (array) ($message->payload['files'] ?? [])) }}" @endif>
                {{ $message->content }}
                @if (isset($message->payload['before'], $message->payload['after']))
                    · {{ __(':before → :after tokens', ['before' => \Illuminate\Support\Number::abbreviate($message->payload['before']), 'after' => \Illuminate\Support\Number::abbreviate($message->payload['after'])]) }}
                @endif
            </span>
            <span class="h-px flex-1 bg-zinc-200 dark:bg-zinc-700"></span>
        </div>
    @elseif (($message->payload['code'] ?? null) === 'interrupted')
        <div class="flex items-center gap-2 px-1.5 text-xs text-zinc-500">
            <flux:icon.stop-circle variant="micro" class="size-3.5 text-zinc-400" /> {{ $message->content }}
        </div>
    @else
        <flux:callout :variant="match ($level) { 'error' => 'danger', 'warning' => 'warning', default => 'secondary' }" :icon="$level === 'info' ? 'information-circle' : 'exclamation-triangle'">
            <flux:callout.text><span class="whitespace-pre-wrap break-words">{{ $message->content }}</span></flux:callout.text>
        </flux:callout>
    @endif
@endif
