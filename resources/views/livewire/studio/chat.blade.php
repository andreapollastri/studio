@php
    use App\Agents\Agent;
    use App\Enums\ConversationStatus;
    use App\Models\Conversation;

    $pending = $this->pending;
    $signal = $conversation->signal();
    $open = $conversation->workspace->isRunning() && $conversation->acceptsMessages();
@endphp

<div
    class="flex h-full min-h-0 flex-col"
    {{-- while something is under way and no websocket brings the news, the page asks every few seconds --}}
    data-polling="{{ $conversation->isBusy() || in_array($conversation->sandboxStatus(), [Conversation::SANDBOX_CREATING, Conversation::SANDBOX_REMOVING], true) ? '1' : '0' }}"
    {{-- what calls the person back when they are on another tab (resources/js/chat-stream.js) --}}
    data-signal="{{ $signal }}"
    data-name="{{ $conversation->displayTitle() }}"
    data-said="{{ $signal === 'asking' && $pending ? __(':Agent waits for you: :what', ['agent' => $conversation->agentLabel(), 'what' => \Illuminate\Support\Str::limit($pending->summary(), 120)]) : ($signal === 'failed' ? __('The turn failed.') : __(':Agent has finished.', ['agent' => $conversation->agentLabel()])) }}"
    x-data="chatStream(@js($conversation->uuid))"
    x-on:studio-shot.window="shot = $event.detail.src"
    x-on:keydown.escape.window="shot = null"
>
    <div class="flex items-center justify-between gap-3 border-b border-zinc-200 px-4 py-2 dark:border-zinc-700 max-md:gap-2 max-md:px-3">
        <div class="min-w-0">
            <div class="truncate text-sm font-medium">{{ $conversation->displayTitle() }}</div>
            <x-studio.status-bar :conversation="$conversation" :can-chat="$canChat" class="studio-status-bar mt-1" />
        </div>
        <div class="flex items-center gap-1 max-md:shrink-0">
            <flux:button size="xs" variant="ghost" :icon="$showTools ? 'eye-slash' : 'eye'" wire:click="$toggle('showTools')" :tooltip="$showTools ? __('Hide details') : __('Details')" :aria-label="$showTools ? __('Hide details') : __('Details')" />
            <flux:dropdown position="bottom" align="end">
                <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('More')" />
                <flux:menu>
                    @if ($canChat)
                        <flux:menu.item icon="adjustments-horizontal" x-on:click="$flux.modal('chat-settings').show()">{{ __('Model & mode') }}</flux:menu.item>
                        @if ($conversation->runsOn() === Agent::Claude && filled($conversation->agent_session_id))
                            <flux:menu.item icon="arrows-pointing-in" wire:click="compact" :disabled="$conversation->isBusy() || ! $open">{{ __('Summarise to make room') }}</flux:menu.item>
                        @endif
                    @endif
                    <flux:menu.item icon="bell" x-on:click="toggleNotify()"><span x-text="notifying ? @js(__('Stop notifying me')) : @js(__('Notify me when it asks or finishes'))"></span></flux:menu.item>
                    <flux:menu.item icon="arrow-down-tray" wire:click="download">{{ __('Download as Markdown') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </div>
    </div>

    @if ($conversation->isSandboxed())
        @include('livewire.studio.partials.chat.sandbox')
    @endif

    <div
        x-show="paused"
        x-cloak
        class="border-b border-amber-200 bg-amber-50 px-4 py-1.5 text-xs text-amber-800 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-200 max-md:px-3"
    >{{ __('Live updates paused: the chat refreshes every few seconds while the agent works') }}</div>

    <div
        id="chat-messages"
        class="relative min-h-0 flex-1 overflow-y-auto px-4 py-4 [overflow-anchor:none] max-xl:overscroll-contain max-md:px-3"
        x-data="chatScroll"
        x-on:scroll.passive="check()"
        x-on:click.capture="reading($event)"
        x-on:chat-updated.window="$nextTick(() => follow())"
        x-on:chat-sent.window="$nextTick(() => jump())"
    >
        <div x-ref="list" class="mx-auto w-full max-w-3xl space-y-3">
            @if ($this->hasEarlier)
                <div class="flex justify-center">
                    <flux:button size="xs" variant="ghost" icon="arrow-up" x-on:click="earlier()">{{ __('Show earlier messages') }}</flux:button>
                </div>
            @endif

            @forelse ($this->rows as $row)
                @php($first = $row['messages'][0])
                @if ($row['kind'] === 'agents')
                    {{-- subagents started together ran in parallel: side by side --}}
                    <div class="space-y-1.5" wire:key="agents-{{ $first->id }}">
                        @if (count($row['messages']) > 1)
                            <div class="flex items-center gap-1.5 text-[11px] font-medium uppercase tracking-wide text-zinc-400">
                                <flux:icon.squares-2x2 class="size-3.5" /> {{ __(':count subagents in parallel', ['count' => count($row['messages'])]) }}
                            </div>
                        @endif
                        <div @class(['grid gap-2', 'sm:grid-cols-2' => count($row['messages']) > 1])>
                            @foreach ($row['messages'] as $call)
                                <x-studio.agent
                                    :call="$call"
                                    :result="$this->toolResults->get($call->tool_use_id)"
                                    :steps="$this->children->get($call->tool_use_id, collect())"
                                    :results="$this->toolResults"
                                    :conversation="$conversation"
                                    :show-tools="$showTools"
                                    :working="$conversation->isBusy() && $call->id > $this->turnStart"
                                    :can-chat="$canChat"
                                />
                            @endforeach
                        </div>
                    </div>
                @elseif ($row['kind'] === 'looked')
                    <x-studio.looked :details="$showTools" :calls="array_map(fn ($message) => ['id' => $message->id, 'toolUseId' => (string) $message->tool_use_id, 'call' => $this->call($message)], $row['messages'])" />
                @elseif ($row['kind'] === 'turn')
                    <x-studio.turn :turn="$row['turn']" wire:key="turn-{{ $first->id }}" />
                @else
                    <x-studio.message
                        :message="$first"
                        :call="$first->kind === \App\Models\Message::KIND_TOOL_USE ? $this->call($first) : null"
                        :result="$this->toolResults->get($first->tool_use_id)"
                        :show-tools="$showTools"
                        :conversation="$conversation"
                        :can-chat="$canChat && $open"
                        wire:key="message-{{ $first->id }}"
                    />
                @endif
            @empty
                <div class="space-y-5 py-10 text-center" x-show="outgoing === ''">
                    <div class="text-sm text-zinc-500">
                        {{ match ($conversation->runsOn()) {
                            Agent::Cursor => __('Write what you want to achieve. Cursor works in your workspace, within its own permission rules.'),
                            Agent::Codex => __('Write what you want to achieve. Codex works in your workspace, as far as the mode lets it: Model & mode says how far.'),
                            Agent::Local => __('Write what you want to achieve. The model runs on this server: nothing you write or it reads leaves it. Model & mode says how far it may go.'),
                            default => __('Write what you want to achieve. Your AI agent works in your workspace and asks you before sensitive actions.'),
                        } }}
                    </div>
                    @if ($canChat && $open)
                        <div class="flex flex-wrap justify-center gap-2">
                            @foreach ([__('Explain how this project is made'), __('Run the tests and fix what fails'), __('Review the last commits for bugs'), __('What would you improve first?')] as $idea)
                                <button type="button" x-on:click="$dispatch('chat-write', { text: @js($idea) })" class="cursor-pointer rounded-full border border-zinc-200 px-3 py-1.5 text-xs text-zinc-600 transition hover:border-zinc-300 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:border-zinc-500 dark:hover:bg-zinc-800">{{ $idea }}</button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforelse

            @include('livewire.studio.partials.chat.live')

            @if ($conversation->status === ConversationStatus::Failed && $canChat)
                <div wire:key="after-failure" class="space-y-3">
                    @if ($open && $this->turnStart > 0)
                        <flux:button size="sm" icon="arrow-path" wire:click="retry">{{ __('Try again') }}</flux:button>
                    @endif
                    @if ($localFallback)
                        {{-- The provider did not answer (a limit, an outage, a sign-in that expired): the server's own model is one click away --}}
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/60">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0 flex-1 basis-64">
                                    <div class="text-sm font-semibold">{{ __(':Agent did not get through', ['agent' => $conversation->agentLabel()]) }}</div>
                                    <flux:text class="mt-0.5 text-xs">{{ __('This server has a model of its own. The conversation can go on there: no account, nothing leaves the server. It starts fresh, so say where you were; you can switch back in Model & mode.') }}</flux:text>
                                </div>
                                <flux:button size="sm" icon="cpu-chip" wire:click="continueOnLocal">{{ __('Continue on the local model') }}</flux:button>
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        <button
            type="button"
            x-show="! stick"
            x-cloak
            x-on:click="jump()"
            class="sticky bottom-2 z-10 mx-auto mt-3 flex items-center gap-1.5 rounded-full border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 shadow-sm hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800"
        >
            <flux:icon.arrow-down class="size-3.5" /> {{ __('Jump to latest') }}
        </button>
    </div>

    {{-- What waits for the person stays over the input, whatever the list shows --}}
    @if ($pending || $this->board || ($canChat && $conversation->hasFollowUp()))
        <div class="px-4 max-md:px-2">
            <div class="mx-auto w-full max-w-3xl space-y-2 pb-2">
                @if ($this->board)
                    @include('livewire.studio.partials.chat.board')
                @endif

                @if ($pending?->isQuestion())
                    @include('livewire.studio.partials.chat.questions')
                @elseif ($pending?->tool_name === 'ExitPlanMode')
                    @include('livewire.studio.partials.chat.plan')
                @elseif ($pending)
                    @include('livewire.studio.partials.chat.permission')
                @endif

                @if ($canChat && $conversation->hasFollowUp())
                    @include('livewire.studio.partials.chat.follow-up')
                @endif
            </div>
        </div>
    @endif

    @if ($canChat)
        @include('livewire.studio.partials.chat.composer')
        @include('livewire.studio.partials.chat.settings')

        <flux:modal name="rewind" class="md:w-[30rem]">
            <div class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('Restore the files?') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('The files the agent edited since this message go back to how they were before it. What commands changed (a migration, a build) and the conversation stay as they are.') }}</flux:text>
                </div>
                @if ($rewinding)
                    <div class="max-h-60 overflow-auto rounded-lg border border-zinc-200 p-2 font-mono text-xs dark:border-zinc-700">
                        @foreach ($rewinding['files'] as $file)
                            <div class="truncate" title="{{ $file }}">{{ $file }}</div>
                        @endforeach
                    </div>
                    <div class="flex items-center gap-2 text-xs text-zinc-500">
                        {{ trans_choice(':count file|:count files', count($rewinding['files'])) }}
                        <x-studio.changed :added="$rewinding['insertions']" :removed="$rewinding['deletions']" />
                    </div>
                @endif
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="danger" icon="arrow-uturn-left" wire:click="rewind">{{ __('Restore') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif

    {{-- a screenshot full size, over everything; a click or Esc closes it --}}
    <div x-show="shot" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 sm:p-10" x-on:click="shot = null" role="dialog" aria-modal="true" aria-label="{{ __('Screenshot') }}">
        <img x-bind:src="shot" alt="{{ __('Screenshot') }}" class="max-h-full max-w-full rounded-lg shadow-2xl">
        <a x-bind:href="shot" target="_blank" class="absolute right-4 top-4 rounded-md bg-white/10 p-2 text-white hover:bg-white/20" x-on:click.stop aria-label="{{ __('Open in a new tab') }}">
            <flux:icon.arrow-top-right-on-square class="size-5" />
        </a>
    </div>
</div>
