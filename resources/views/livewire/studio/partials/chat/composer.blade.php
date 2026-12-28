{{-- The input (resources/js/chat-composer.js): the text, what goes with it, and how the next turn runs --}}
@php
    use App\Agents\Agent;
    use App\Models\Conversation;

    $agent = $conversation->runsOn();
    $busy = $conversation->isBusy();
    $context = $conversation->contextUsage();
    $modeIcons = ['auto' => 'rocket-launch', 'plan' => 'map', 'acceptEdits' => 'pencil-square', 'default' => 'hand-raised'];
    $mode = $conversation->permission_mode;
    $chosen = \App\Claude\ModelName::label($conversation->model);
    $runs = \App\Claude\ModelName::label($conversation->runtime['model'] ?? null);
    $name = $conversation->agentLabel();
    // a question or a plan is answered on its card; anything else can be allowed from the keyboard
    $allows = $pending && ! $pending->isQuestion() && $pending->tool_name !== 'ExitPlanMode' ? $pending->uuid : '';
    $placeholder = match (true) {
        ! $conversation->workspace->isRunning() => __('Start the workspace to write'),
        $conversation->sandboxStatus() === Conversation::SANDBOX_CREATING => __('The sandbox is being prepared…'),
        ! $conversation->acceptsMessages() => __('This conversation is history: its sandbox is gone'),
        $pending !== null => __(':Agent waits for your answer above', ['agent' => $name]),
        $busy => __(':Agent is working… write what comes next', ['agent' => $name]),
        $conversation->isSandboxed() => __('Write to :agent in the sandbox…', ['agent' => $name]),
        default => __('Write to :agent…', ['agent' => $name]),
    };
    // what the keys do now, under the input
    $keys = match (true) {
        $allows !== '' => __('⌘/Ctrl+⏎ allows it, ⏎ queues a message for after, Esc stops'),
        $busy => __('⏎ queues it for the end of the turn, ⌘/Ctrl+⏎ sends it now, Esc stops'),
        default => __('⏎ to send, ⇧⏎ new line, / for skills, @ for files'),
    };
    $tool = 'inline-flex h-7 cursor-pointer items-center gap-1 rounded-lg px-1.5 text-xs text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-800 disabled:cursor-default disabled:opacity-50 dark:hover:bg-zinc-800 dark:hover:text-zinc-200';
@endphp
<div class="px-4 pb-3 max-md:px-2 max-md:pb-2">
    <form
        class="relative mx-auto w-full max-w-3xl"
        x-data="chatComposer"
        data-conversation="{{ $conversation->uuid }}"
        data-busy="{{ $busy ? '1' : '0' }}"
        data-attached="{{ $attached === [] ? '0' : '1' }}"
        data-mode="{{ $mode }}"
        data-modes="{{ json_encode(array_keys($quickModes)) }}"
        data-permission="{{ $allows }}"
        x-on:submit.prevent="press()"
        x-on:chat-write.window="put($event.detail.text)"
        x-on:dragover.prevent="dragging = {{ $open ? 'true' : 'false' }}"
        x-on:dragleave.prevent="if (! $root.contains($event.relatedTarget)) dragging = false"
        x-on:drop.prevent="dropped($event)"
    >
        {{-- "/" the skills and commands this conversation can start, "@" the files of the workspace --}}
        <div x-show="open" x-cloak x-ref="menu" x-on:click.outside="menu = null" class="absolute inset-x-0 bottom-full z-20 mb-1 overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900" role="listbox" x-bind:aria-label="menu === 'files' ? @js(__('Files')) : @js(__('Skills'))">
            <div class="max-h-72 overflow-auto py-1">
                <div x-show="loading" class="px-3 py-2 text-xs text-zinc-500" x-text="menu === 'files' ? @js(__('Looking for files…')) : @js(__('Reading the skills…'))"></div>
                <div x-show="! loading && problem !== ''" class="px-3 py-2 text-xs text-red-600" x-text="problem"></div>
                <div x-show="! loading && problem === '' && shown.length === 0" class="px-3 py-2 text-xs text-zinc-500">
                    <span x-show="menu === 'files'">{{ __('No file with this name.') }}</span>
                    <span x-show="menu === 'skills' && (found ?? []).length > 0" x-text="@js(__('Nothing matches')) + ' /' + query"></span>
                    <span x-show="menu === 'skills' && (found ?? []).length === 0">{{ match (true) {
                        $agent === Agent::Cursor => __('No skills or commands found in the workspace (.cursor/skills, .claude/skills, .larapilot/skills, .partitura/skills) or in your agent folders.'),
                        $agent->onCodex() => __('No skills found in the workspace (.agents/skills, .codex/skills, .claude/skills, .larapilot/skills, .partitura/skills).'),
                        default => __('No skills or commands found in the workspace (.claude/skills, .larapilot/skills, .partitura/skills, .claude/commands) or in your Claude folder (~/.claude/skills, ~/.claude/commands).'),
                    } }}</span>
                </div>
                <template x-for="(item, i) in shown" :key="item.path ?? item.name">
                    <button type="button" role="option" :aria-selected="i === index"
                        class="flex w-full items-baseline gap-2 px-3 py-1.5 text-start text-sm"
                        :class="i === index ? 'bg-zinc-100 dark:bg-zinc-800' : 'hover:bg-zinc-50 dark:hover:bg-zinc-800/60'"
                        x-on:mousemove="index = i"
                        x-on:mousedown.prevent="choose(item)">
                        <span x-show="menu === 'skills'" class="shrink-0 font-mono font-medium" x-text="'/' + item.name"></span>
                        <span x-show="menu === 'skills' && item.argument_hint" class="shrink-0 font-mono text-xs text-zinc-400" x-text="item.argument_hint"></span>
                        <span x-show="menu === 'skills'" class="min-w-0 flex-1 truncate text-xs text-zinc-500" x-text="item.description"></span>
                        <span x-show="menu === 'skills'" class="shrink-0 text-[10px] text-zinc-400 max-sm:hidden" x-text="item.source"></span>
                        <span x-show="menu === 'files'" class="shrink-0 truncate font-medium" x-text="(item.path ?? '').split('/').pop() + (item.type === 'dir' ? '/' : '')"></span>
                        <span x-show="menu === 'files'" class="min-w-0 flex-1 truncate font-mono text-xs text-zinc-400" x-text="(item.path ?? '').split('/').slice(0, -1).join('/')"></span>
                    </button>
                </template>
            </div>
            <div x-show="shown.length > 0" class="border-t border-zinc-100 px-3 py-1 text-[11px] text-zinc-400 dark:border-zinc-800" x-text="menu === 'files' ? @js(__('⏎ put it in the message · Esc close')) : @js(__('⏎ start it · Tab write a request after it · Esc close'))"></div>
        </div>

        <div
            @class([
                'rounded-2xl border bg-white shadow-xs transition focus-within:border-zinc-400 dark:bg-zinc-900 dark:focus-within:border-zinc-500',
                'border-zinc-200 dark:border-zinc-700' => $mode !== 'plan',
                'border-sky-300 dark:border-sky-800' => $mode === 'plan',
                'opacity-60' => ! $open,
            ])
            x-bind:class="dragging && 'ring-2 ring-sky-400'"
        >
            <div x-show="dragging" x-cloak class="px-4 pt-3 text-xs font-medium text-sky-600">{{ __('Drop the files here: they go to the agent with your message') }}</div>

            @if ($attached !== [])
                <div class="flex flex-wrap gap-2 px-3 pt-3">
                    @foreach ($attached as $file)
                        <div wire:key="attached-{{ $file['kept'] }}" class="group/file relative">
                            <x-studio.attachment :file="$file" :conversation="$conversation" class="h-14!" />
                            <button type="button" wire:click="detach(@js($file['kept']))" class="absolute -end-1.5 -top-1.5 cursor-pointer rounded-full border border-zinc-200 bg-white p-0.5 text-zinc-500 shadow-xs hover:text-zinc-900 dark:border-zinc-600 dark:bg-zinc-800 dark:hover:text-white" aria-label="{{ __('Remove :name', ['name' => $file['name']]) }}">
                                <flux:icon.x-mark variant="micro" class="size-3" />
                            </button>
                        </div>
                    @endforeach
                </div>
            @endif
            <div x-show="sending" x-cloak class="flex items-center gap-2 px-4 pt-3 text-xs text-zinc-500">
                <flux:icon.loading class="size-3.5" />
                <span class="min-w-0 truncate" x-text="sending?.name"></span>
                <span class="tabular-nums" x-text="sending?.progress ? `${sending.progress}%` : ''"></span>
            </div>
            <div x-show="trouble !== ''" x-cloak x-text="trouble" class="px-4 pt-2 text-xs text-red-600"></div>
            @error('attached') <div class="px-4 pt-2 text-xs text-red-600">{{ $message }}</div> @enderror
            @error('draft') <div class="px-4 pt-2 text-xs text-red-600">{{ $message }}</div> @enderror

            <textarea
                wire:model="draft"
                x-ref="input"
                x-on:focus="warm()"
                x-on:input="typed($event)"
                x-on:keydown="key($event)"
                x-on:paste="pasted($event)"
                rows="1"
                class="chat-input block max-h-[40vh] min-h-11 w-full resize-none bg-transparent px-4 pb-1 pt-3 text-sm leading-relaxed outline-none placeholder:text-zinc-400 disabled:cursor-not-allowed"
                placeholder="{{ $placeholder }}"
                aria-label="{{ __('Message') }}"
                autocomplete="off"
                @disabled(! $open)
            ></textarea>

            <div class="flex items-center gap-1 px-2 pb-2">
                <button type="button" class="{{ $tool }}" x-on:click="$refs.files.click()" @disabled(! $open) title="{{ __('Attach files') }}" aria-label="{{ __('Attach files') }}">
                    <flux:icon.plus variant="mini" class="size-4" />
                </button>
                <input type="file" multiple class="hidden" x-ref="files" x-on:change="attach([...$event.target.files]); $event.target.value = ''" tabindex="-1">

                <flux:dropdown position="top" align="start">
                    <button type="button" @class([
                        $tool,
                        'text-orange-700! dark:text-orange-300!' => $mode === 'auto',
                        'text-sky-700! dark:text-sky-300!' => $mode === 'plan',
                    ]) title="{{ __('Mode (⇧Tab for the next one)') }}">
                        <flux:icon :name="$modeIcons[$mode] ?? 'hand-raised'" variant="micro" class="size-3.5" />
                        <span class="max-sm:hidden">{{ $conversation->modeLabel() }}</span>
                        <flux:icon.chevron-down variant="micro" class="size-3 text-zinc-400" />
                    </button>
                    <flux:menu class="max-w-xs">
                        @foreach ($quickModes as $value => $definition)
                            <flux:menu.item wire:click="changeMode('{{ $value }}')" :icon="$modeIcons[$value] ?? 'hand-raised'" class="items-start!">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 font-medium">{{ $definition['label'] }}@if ($value === $mode)<flux:icon.check variant="micro" class="size-3.5 text-emerald-600" />@endif</div>
                                    <div class="whitespace-normal text-xs font-normal text-zinc-500">{{ $definition['hint'] }}</div>
                                </div>
                            </flux:menu.item>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>

                <button type="button" class="{{ $tool }} min-w-0" x-on:click="$flux.modal('chat-settings').show()" title="{{ __('Model & mode') }}">
                    <span class="truncate">
                        @if ($agent === Agent::Cursor)
                            {{ $chosen ?? 'Cursor' }}
                        @elseif ($agent === Agent::Local)
                            {{ $chosen ?? $runs ?? \App\Claude\ModelName::label(app(\App\Inference\Inference::class)->defaultModel()) ?? __('Local model') }}
                        @elseif ($chosen)
                            {{ $chosen }}
                        @else
                            {{ __('Default') }}@if ($runs)<span class="opacity-70"> · {{ $runs }}</span>@endif
                        @endif
                    </span>
                    @if ($agent->hasEffort())
                        <span class="shrink-0 opacity-70 max-sm:hidden">· {{ __('effort :level', ['level' => mb_strtolower(__((string) (config('studio.efforts')[(string) $conversation->effort] ?? $conversation->effort ?: 'Default')))]) }}</span>
                    @endif
                </button>

                @if ($troubledServers !== [])
                    <span class="inline-flex items-center gap-1 rounded-md bg-amber-50 px-1.5 py-0.5 text-[11px] text-amber-800 dark:bg-amber-950/50 dark:text-amber-300" title="{{ __('The agent works without them: check them in the project settings, or in .mcp.json') }}">
                        <flux:icon.exclamation-triangle variant="micro" class="size-3" />
                        <span class="max-w-32 truncate">{{ implode(', ', array_column($troubledServers, 'name')) }}</span>
                    </span>
                @endif

                <div class="ms-auto flex shrink-0 items-center gap-1">
                    @if ($context !== null)
                        <x-studio.context-meter :usage="$context" :can-compact="$agent === Agent::Claude && ! $busy && $open" :breaks-down="$agent === Agent::Claude" />
                    @endif
                    @if ($busy)
                        <button type="button" x-show="filled || $root.dataset.attached === '1'" x-cloak x-on:click="stop()" class="{{ $tool }}" title="{{ __('Stop the agent (Esc)') }}" aria-label="{{ __('Stop the agent') }}">
                            <flux:icon.stop variant="mini" class="size-4" />
                        </button>
                    @endif
                    <button
                        type="submit"
                        class="inline-flex size-8 cursor-pointer items-center justify-center rounded-full bg-zinc-900 text-white transition hover:bg-zinc-700 disabled:cursor-default disabled:bg-zinc-200 disabled:text-zinc-400 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200 dark:disabled:bg-zinc-700 dark:disabled:text-zinc-500"
                        @if ($open)
                            x-bind:disabled="{{ $busy || $attached !== [] ? 'false' : '! filled' }} || sending !== null"
                        @else
                            disabled
                        @endif
                        x-bind:title="{{ $busy ? 'filled ? '.\Illuminate\Support\Js::from(__('Queue it for the end of this turn')).' : '.\Illuminate\Support\Js::from(__('Stop the agent (Esc)')) : \Illuminate\Support\Js::from(__('Send')) }}"
                        aria-label="{{ $busy ? __('Queue or stop') : __('Send') }}"
                    >
                        @if ($busy)
                            <flux:icon.stop variant="mini" class="size-4" x-show="! filled && $root.dataset.attached !== '1'" />
                            <flux:icon.arrow-up variant="mini" class="size-4" x-show="filled || $root.dataset.attached === '1'" x-cloak />
                        @else
                            <flux:icon.arrow-up variant="mini" class="size-4" />
                        @endif
                    </button>
                </div>
            </div>
        </div>
        @if ($open)
            <div class="chat-keys mt-1.5 truncate text-center text-[11px] text-zinc-400 max-md:hidden">{{ $keys }}</div>
        @endif
    </form>
</div>
