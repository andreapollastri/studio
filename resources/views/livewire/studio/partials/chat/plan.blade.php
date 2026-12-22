{{-- The plan the agent made in plan mode: read it, let it go on in a mode, or say what to change --}}
@php
    $plan = \App\Chat\ToolCall::about((string) $pending->tool_name, (array) $pending->input, $conversation->root())->plan();
    $goOn = array_intersect_key($quickModes, array_flip(['acceptEdits', 'auto', 'default']));
    $goOn = array_filter(['acceptEdits' => $goOn['acceptEdits'] ?? null, 'default' => $goOn['default'] ?? null, 'auto' => $goOn['auto'] ?? null]);
    $firstMode = array_key_first($goOn);
@endphp
<div wire:key="plan-{{ $pending->uuid }}" x-data="{ telling: false, because: '' }" class="overflow-hidden rounded-xl border border-sky-300 bg-white shadow-xs dark:border-sky-800 dark:bg-zinc-900" role="group" aria-label="{{ __('The plan') }}">
    <div class="flex items-center gap-2 border-b border-sky-200 bg-sky-50 px-4 py-2 text-sm font-semibold dark:border-sky-900/60 dark:bg-sky-950/40">
        <flux:icon.map variant="mini" class="size-4 text-sky-600" /> {{ __(':Agent has a plan', ['agent' => $conversation->agentLabel()]) }}
    </div>
    <div class="max-h-[45vh] overflow-auto px-4 py-3">
        <x-studio.prose :text="$plan !== '' ? $plan : __('The plan is empty.')" />
    </div>
    @if ($canChat)
        <div class="flex flex-wrap items-center gap-2 border-t border-zinc-200 px-4 py-2.5 dark:border-zinc-700" x-show="! telling">
            @if ($firstMode !== null)
                <flux:button size="sm" variant="primary" icon="play" wire:click="approvePlan('{{ $pending->uuid }}', '{{ $firstMode }}')" :title="$goOn[$firstMode]['hint']">{{ __('Go on') }} · {{ $goOn[$firstMode]['label'] }}</flux:button>
                @foreach (array_slice($goOn, 1, null, true) as $value => $definition)
                    <flux:button size="sm" wire:click="approvePlan('{{ $pending->uuid }}', '{{ $value }}')" :title="$definition['hint']">{{ $definition['label'] }}</flux:button>
                @endforeach
            @endif
            <flux:button size="sm" variant="ghost" class="ms-auto" x-on:click="telling = true; $nextTick(() => $refs.because.focus())">{{ __('Change the plan…') }}</flux:button>
        </div>
        <form class="flex items-center gap-2 border-t border-zinc-200 px-4 py-2.5 dark:border-zinc-700" x-show="telling" x-cloak x-on:submit.prevent="$wire.deny('{{ $pending->uuid }}', because)">
            <input x-ref="because" x-model="because" x-on:keydown.escape.stop="telling = false" maxlength="4000" class="min-w-0 flex-1 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-sm outline-none focus:border-zinc-400 dark:border-zinc-600 dark:bg-zinc-900" placeholder="{{ __('What should change? It plans again') }}" aria-label="{{ __('What should change') }}">
            <flux:button type="submit" size="sm" variant="primary">{{ __('Keep planning') }}</flux:button>
            <flux:button type="button" size="sm" variant="ghost" x-on:click="telling = false">{{ __('Back') }}</flux:button>
        </form>
    @endif
</div>
