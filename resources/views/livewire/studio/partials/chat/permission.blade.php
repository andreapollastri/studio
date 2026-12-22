{{-- A tool waits for the person: what it is about to do, as it will be done --}}
@php
    $asks = \App\Chat\ToolCall::about((string) $pending->tool_name, (array) $pending->input, $conversation->root());
    $diff = $asks->diff();
    $command = $asks->command();
    $agent = $conversation->agentLabel();
    $title = match ($asks->tool) {
        'Bash', 'PowerShell' => __(':Agent wants to run a command', ['agent' => $agent]),
        'Edit', 'NotebookEdit' => __(':Agent wants to edit :file', ['agent' => $agent, 'file' => $asks->subject()]),
        'Write' => __(':Agent wants to write :file', ['agent' => $agent, 'file' => $asks->subject()]),
        'WebFetch' => __(':Agent wants to read a web page', ['agent' => $agent]),
        default => __(':Agent wants to use :tool', ['agent' => $agent, 'tool' => $asks->label()]),
    };
    $said = $asks->purpose() !== '' ? $asks->purpose() : (string) $pending->description;
@endphp
<div wire:key="permission-{{ $pending->uuid }}" x-data="{ telling: false, because: '' }" class="overflow-hidden rounded-xl border border-amber-300 bg-amber-50 dark:border-amber-700/60 dark:bg-amber-950/30" role="group" aria-label="{{ $title }}">
    <div class="flex items-start gap-2.5 px-4 pt-3">
        <flux:icon.hand-raised variant="mini" class="mt-0.5 size-4 shrink-0 text-amber-600" />
        <div class="min-w-0 flex-1">
            <div class="flex items-baseline gap-2">
                <div class="min-w-0 break-words text-sm font-semibold">{{ $title }}</div>
                @if ($waiting > 1)
                    <div class="ms-auto shrink-0 text-xs tabular-nums text-zinc-500">{{ __('1 of :count waiting', ['count' => $waiting]) }}</div>
                @endif
            </div>
            @if ($said !== '' && ! in_array($said, [$command, $asks->subject()], true))
                <div class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-300">{{ $said }}</div>
            @endif
        </div>
    </div>

    <div class="mx-4 mt-2.5 overflow-hidden rounded-lg border border-amber-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        @if ($command !== null)
            <pre class="max-h-56 overflow-auto whitespace-pre-wrap break-words bg-zinc-950 px-3 py-2 font-mono text-xs leading-relaxed text-zinc-100"><span class="select-none text-emerald-400">$ </span>{{ $command }}</pre>
        @elseif ($diff !== null)
            <x-studio.edit-diff :diff="$diff" class="max-h-[38vh]" />
        @elseif ($asks->subject() !== '' && $asks->arguments() === '')
            <div class="break-words px-3 py-2 font-mono text-xs">{{ $asks->subject() }}</div>
        @else
            <pre class="max-h-56 overflow-auto whitespace-pre-wrap break-words px-3 py-2 font-mono text-xs">{{ $asks->json() !== '' ? $asks->json() : $pending->summary() }}</pre>
        @endif
    </div>

    @if ($canChat)
        <div class="flex flex-wrap items-center gap-2 px-4 pb-3 pt-2.5" x-show="! telling">
            <flux:button size="sm" variant="primary" icon="check" wire:click="allow('{{ $pending->uuid }}')" :title="__('⌘/Ctrl+Enter in the empty input')">{{ __('Allow') }}</flux:button>
            @if ($alwaysRule)
                <flux:button size="sm" icon="check-badge" wire:click="allowAlways('{{ $pending->uuid }}')" :title="__('Allowed now and from now on, for you on this project; remove it in Model & mode.')">
                    {{ __('Always allow') }} <span class="ms-1 max-w-[14rem] truncate font-mono text-xs">{{ \App\Claude\AllowRules::label($alwaysRule) }}</span>
                </flux:button>
            @endif
            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="deny('{{ $pending->uuid }}')">{{ __('Deny') }}</flux:button>
            <flux:button size="sm" variant="ghost" class="ms-auto" x-on:click="telling = true; $nextTick(() => $refs.because.focus())">{{ __('Do this instead…') }}</flux:button>
        </div>
        <form class="flex items-center gap-2 px-4 pb-3 pt-2.5" x-show="telling" x-cloak x-on:submit.prevent="$wire.deny('{{ $pending->uuid }}', because)">
            <input x-ref="because" x-model="because" x-on:keydown.escape.stop="telling = false" maxlength="4000" class="min-w-0 flex-1 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-sm outline-none focus:border-zinc-400 dark:border-zinc-600 dark:bg-zinc-900" placeholder="{{ __('Say what to do instead: it goes on from there') }}" aria-label="{{ __('What to do instead') }}">
            <flux:button type="submit" size="sm" variant="primary">{{ __('Send') }}</flux:button>
            <flux:button type="button" size="sm" variant="ghost" x-on:click="telling = false">{{ __('Back') }}</flux:button>
        </form>
        @if (! $alwaysRule && $conversation->permission_mode === 'default')
            <flux:text class="-mt-1 px-4 pb-3 text-xs">{{ __('Asked too often? In Model & mode, "Ask, edits allowed" lets file edits run, and Autopilot lets a classifier decide instead of you.') }}</flux:text>
        @endif
    @else
        <div class="pb-3"></div>
    @endif
</div>
