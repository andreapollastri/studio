@php($config = $read['data'] ?? [])
@php($known = array_intersect_key(\App\Livewire\Projects\Cipi\DeployConfigCard::steps(), $config))
<x-cipi.card icon="list-bullet" :title="__('What a deploy does')" :read="$read">
    <x-slot:actions>
        @if ($config !== [] && ! $editing)
            <flux:button size="xs" icon="pencil-square" wire:click="edit">{{ __('Change') }}</flux:button>
        @endif
    </x-slot:actions>

    @if ($editing)
        <form wire:submit="save" class="space-y-4">
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($known as $step => $label)
                    <flux:checkbox wire:model="steps.{{ $step }}" :label="$label" wire:key="step-{{ $step }}" />
                @endforeach
            </div>
            @if (array_key_exists('node_build', $config))
                <flux:input wire:model="node_build" class="font-mono text-xs" :label="__('Frontend build')" placeholder="npm ci && npm run build" />
            @endif
            @if (array_key_exists('extra_artisan', $config))
                <flux:textarea wire:model="extra_artisan" rows="3" class="font-mono text-xs" :label="__('More Artisan commands')" placeholder="app:warm-cache" :description:trailing="__('One per line, without php artisan in front, run in this order.')" />
            @endif
            <div class="grid gap-3 sm:grid-cols-3">
                <flux:input wire:model="keep_releases" type="number" min="1" max="20" :label="__('Releases kept')" />
                @if (array_key_exists('build_timeout', $config))<flux:input wire:model="build_timeout" type="number" min="60" max="3600" :label="__('Build, at most (seconds)')" />@endif
                @if (array_key_exists('step_timeout', $config))<flux:input wire:model="step_timeout" type="number" min="60" max="1800" :label="__('Each step, at most (seconds)')" />@endif
            </div>
            <div class="flex gap-2">
                <flux:button type="submit" size="sm" variant="primary">{{ __('Save') }}</flux:button>
                <flux:button size="sm" variant="ghost" wire:click="$set('editing', false)">{{ __('Cancel') }}</flux:button>
            </div>
        </form>
    @else
        <ul class="grid gap-x-6 gap-y-1.5 sm:grid-cols-2">
            @foreach ($known as $step => $label)
                <li class="flex items-center gap-2" wire:key="shown-{{ $step }}">
                    <flux:icon :name="$config[$step] ? 'check' : 'minus'" variant="micro" @class(['size-4', 'text-emerald-500' => $config[$step], 'text-zinc-400' => ! $config[$step]]) />
                    <span @class(['text-zinc-500' => ! $config[$step]])>{{ $label }}</span>
                    <span class="sr-only">{{ $config[$step] ? __('yes') : __('no') }}</span>
                </li>
            @endforeach
        </ul>
        <dl class="space-y-1 text-xs">
            @foreach (array_filter([
                __('Frontend build') => $config['node_build'] ?? null,
                __('More Artisan commands') => implode(', ', array_filter((array) ($config['extra_artisan'] ?? []), 'is_string')),
                __('Releases kept') => $config['keep_releases'] ?? null,
                __('Build, at most') => isset($config['build_timeout']) ? $config['build_timeout'].'s' : null,
                __('Each step, at most') => isset($config['step_timeout']) ? $config['step_timeout'].'s' : null,
            ]) as $label => $value)
                <div class="flex justify-between gap-3"><dt class="shrink-0 text-zinc-500">{{ $label }}</dt><dd class="min-w-0 text-end font-mono break-words">{{ $value }}</dd></div>
            @endforeach
        </dl>
    @endif
</x-cipi.card>
