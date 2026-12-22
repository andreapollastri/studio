{{-- What happens now, as it comes from the channel (resources/js/chat-stream.js): the message just sent, the thinking, the text being typed, the call being written, what the agent waits for --}}
<div x-show="outgoing !== ''" x-cloak class="flex justify-end">
    <div class="max-w-[85%] whitespace-pre-wrap break-words rounded-2xl rounded-br-sm bg-zinc-900 px-4 py-2 text-sm text-white opacity-60 dark:bg-zinc-100 dark:text-zinc-900" x-text="outgoing"></div>
</div>

<div x-show="thought.slice(thoughtCut).trim() !== '' && text === ''" x-cloak class="flex items-start gap-2 px-1.5 text-xs text-zinc-400">
    <flux:icon.light-bulb variant="micro" class="mt-0.5 size-3.5 shrink-0" />
    {{-- the last lines: a long chain of thought runs past, it does not push the chat down --}}
    <div class="chat-thought min-w-0 flex-1"><div class="whitespace-pre-wrap" x-text="thought.slice(thoughtCut).slice(-900)"></div></div>
</div>

<div x-show="text !== ''" x-cloak>
    <div wire:ignore>
        <div x-ref="live" x-show="html !== ''" x-html="html" class="chat-prose chat-live prose prose-sm max-w-none break-words dark:prose-invert"></div>
        <div x-show="html === ''" class="whitespace-pre-wrap text-sm leading-relaxed" x-text="text"></div>
    </div>
</div>

@if ($conversation->status === \App\Enums\ConversationStatus::Running)
    <div class="space-y-1 px-1.5" wire:key="working-{{ $this->turnStart }}">
        <div x-show="writing" x-cloak class="flex min-w-0 items-center gap-2 text-xs">
            <flux:icon.loading class="size-3.5 shrink-0 text-sky-600" />
            <span class="shrink-0 font-medium text-zinc-700 dark:text-zinc-200" x-text="writing?.label"></span>
            <span class="min-w-0 truncate font-mono text-zinc-500" x-text="writing?.subject"></span>
            <span x-show="writing?.lines > 1" class="ms-auto shrink-0 tabular-nums text-zinc-400" x-text="`${writing?.lines} {{ __('lines') }}`"></span>
        </div>
        @php($since = $this->messages->firstWhere('id', $this->turnStart)?->created_at)
        <div class="flex items-center gap-2 text-xs text-zinc-500">
            <flux:icon.loading x-show="! writing" class="size-3.5 shrink-0" />
            <span x-show="note === ''">{{ __(':Agent is working…', ['agent' => $conversation->agentLabel()]) }}</span>
            <span x-show="note !== ''" x-cloak x-text="note" class="text-amber-600 dark:text-amber-400"></span>
            <span wire:ignore class="tabular-nums text-zinc-400" x-data="elapsed({{ $since === null ? 0 : max(0, (int) $since->diffInSeconds(now())) }})" x-text="shown"></span>
        </div>
    </div>
    @if (filled($conversation->runtime['notice'] ?? null))
        {{-- The local agent's model server keeps the turn waiting: the bridge says what for (the model is not in memory yet, the server does not answer) --}}
        <div wire:key="waiting-notice" x-show="text === ''" class="px-1.5 text-xs text-amber-600 dark:text-amber-400">{{ $conversation->runtime['notice'] }}</div>
    @endif
@endif
