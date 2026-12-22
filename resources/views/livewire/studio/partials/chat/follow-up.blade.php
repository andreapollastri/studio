{{-- The next message, waiting for the turn to end: it can go in now, change, or be taken back --}}
@php($steers = $conversation->status === \App\Enums\ConversationStatus::Running && $conversation->runsOn() === \App\Agents\Agent::Claude)
<div wire:key="follow-up" class="flex items-start gap-2 rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-xs dark:border-sky-900/50 dark:bg-sky-950/30">
    <flux:icon.queue-list variant="micro" class="mt-0.5 size-3.5 shrink-0 text-sky-600" />
    <div class="min-w-0 flex-1">
        <div class="font-medium text-sky-900 dark:text-sky-200">{{ __('Next message queued') }}</div>
        <div class="mt-0.5 line-clamp-2 whitespace-pre-line text-sky-800/80 dark:text-sky-300/80" title="{{ $conversation->follow_up }}">{{ $conversation->follow_up }}</div>
        @if (filled($conversation->follow_up_files))
            <div class="mt-0.5 truncate text-sky-800/70 dark:text-sky-300/70">📎 {{ implode(', ', array_column($conversation->follow_up_files, 'name')) }}</div>
        @endif
    </div>
    <div class="flex shrink-0 items-center gap-0.5">
        @if ($steers)
            <flux:button size="xs" variant="ghost" wire:click="steer" :title="__('The agent reads it at its next step, without stopping')">{{ __('Add to this turn') }}</flux:button>
        @endif
        @if ($conversation->isBusy())
            <flux:button size="xs" variant="ghost" wire:click="sendNow" :title="__('Stop the turn and send this next')">{{ __('Send now') }}</flux:button>
        @endif
        <flux:button size="xs" variant="ghost" icon="pencil" wire:click="editFollowUp" :aria-label="__('Edit the queued message')" />
        <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="clearFollowUp" :aria-label="__('Cancel queued message')" />
    </div>
</div>
