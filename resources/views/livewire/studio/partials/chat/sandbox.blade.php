{{-- The conversation's sandbox: its branch, what it holds, and what to do with it --}}
@if ($conversation->isSandboxed())
    @php($sandbox = $conversation->sandbox)
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-violet-200 bg-violet-50/70 px-4 py-2 text-xs dark:border-violet-900/60 dark:bg-violet-950/20 max-md:px-3">
        <span class="flex items-center gap-1.5 font-medium text-violet-700 dark:text-violet-300">
            <flux:icon.beaker class="size-4" /> {{ __('Sandbox') }}
        </span>
        <span class="font-mono text-zinc-600 dark:text-zinc-300">{{ $sandbox['branch'] ?? '' }}</span>
        @switch($conversation->sandboxStatus())
            @case(\App\Models\Conversation::SANDBOX_CREATING)
                <span class="flex items-center gap-1.5 text-zinc-500"><flux:icon.loading class="size-3" /> {{ __('Preparing: a worktree of your workspace, a copy of its database, the build and a preview of its own. It takes a minute or two.') }}</span>
                @break
            @case(\App\Models\Conversation::SANDBOX_READY)
                @if ($sandboxInfo)
                    <span class="text-zinc-500">
                        @if (($sandboxInfo['files'] ?? 0) > 0){{ trans_choice(':count file changed|:count files changed', $sandboxInfo['files']) }} · @endif
                        {{ trans_choice(':count commit ahead of :branch|:count commits ahead of :branch', $sandboxInfo['ahead'] ?? 0, ['branch' => $sandboxInfo['workspace_branch'] ?? '']) }}
                    </span>
                @endif
                @if (filled($sandbox['merged_at'] ?? null))
                    <flux:badge size="sm" color="emerald" icon="check">{{ __('merged') }}</flux:badge>
                @endif
                @if (filled($sandbox['pushed_at'] ?? null))
                    <flux:badge size="sm" color="sky" icon="arrow-up">{{ __('pushed') }}</flux:badge>
                @endif
                @if ($canChat)
                    <span class="ms-auto flex flex-wrap items-center gap-1">
                        @if (filled($sandbox['url'] ?? null))
                            <flux:button size="xs" variant="ghost" icon="arrow-top-right-on-square" :href="$sandbox['url']" target="_blank">{{ __('Preview') }}</flux:button>
                        @endif
                        <flux:button size="xs" variant="primary" icon="arrow-down-on-square" wire:click="mergeSandbox" wire:confirm="{{ __('Commit what the sandbox holds and merge :branch into the branch of your workspace? A conflict leaves both as they are.', ['branch' => $sandbox['branch'] ?? '']) }}" :disabled="$conversation->isBusy()">{{ __('Merge into my workspace') }}</flux:button>
                        <flux:dropdown position="bottom" align="end">
                            <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('More')" />
                            <flux:menu>
                                <flux:menu.item icon="arrow-up-tray" wire:click="pushSandbox" :disabled="$conversation->isBusy()">{{ __('Push the branch') }}</flux:menu.item>
                                <flux:modal.trigger name="remove-sandbox">
                                    <flux:menu.item icon="trash" variant="danger">{{ __('Remove the sandbox') }}</flux:menu.item>
                                </flux:modal.trigger>
                            </flux:menu>
                        </flux:dropdown>
                    </span>
                @endif
                @break
            @case(\App\Models\Conversation::SANDBOX_FAILED)
                <span class="text-red-600 dark:text-red-400">{{ $sandbox['error'] ?? __('The sandbox could not be prepared.') }}</span>
                @if ($canChat)
                    <span class="ms-auto flex gap-1">
                        <flux:button size="xs" variant="primary" icon="arrow-path" wire:click="retrySandbox">{{ __('Try again') }}</flux:button>
                        <flux:modal.trigger name="remove-sandbox"><flux:button size="xs" variant="ghost" icon="trash">{{ __('Remove') }}</flux:button></flux:modal.trigger>
                    </span>
                @endif
                @break
            @case(\App\Models\Conversation::SANDBOX_REMOVING)
                <span class="flex items-center gap-1.5 text-zinc-500"><flux:icon.loading class="size-3" /> {{ __('Removing the sandbox…') }}</span>
                @break
            @default
                <span class="text-zinc-500">{{ __('The sandbox was removed: this conversation stays to read. Start a new one to go on.') }}</span>
        @endswitch
    </div>

    @if ($canChat)
        <flux:modal name="remove-sandbox" class="md:w-[28rem]">
            <div class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('Remove the sandbox?') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Its worktree, database and preview go. This conversation stays, to read. Work not committed is lost.') }}</flux:text>
                </div>
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button wire:click="removeSandbox(false)">{{ __('Remove, keep the branch') }}</flux:button>
                    <flux:button variant="danger" wire:click="removeSandbox(true)">{{ __('Discard with its branch') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
@endif
