@php($settings = array_values(array_filter((array) data_get($ini, 'data.settings', []), 'is_array')))
@php($own = array_values(array_filter($settings, fn ($row) => ! empty($row['set']))))
@php($j = $jit['data'] ?? [])
@php($oc = $octane['data'] ?? [])
<div class="space-y-5">
    @if ($this->can('php-settings'))
        <x-cipi.card icon="cog-6-tooth" :title="__('PHP settings')" :read="$ini" :about="__('The values of this app alone; the rest follow the server. A change restarts the PHP the app shares with others: each stops for a moment.')">
            @if (array_key_exists('fpm', $ini['data'] ?? []) && ! $ini['data']['fpm'])
                <flux:text class="text-sm">{{ __('This app does not run on PHP-FPM: settings of its own would not reach it.') }}</flux:text>
            @else
                @if ($own !== [])
                    <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                        @foreach ($own as $row)
                            <li class="flex flex-wrap items-center gap-2 px-3 py-1.5" wire:key="ini-{{ $row['key'] }}">
                                <span class="font-mono text-xs">{{ $row['key'] }}</span>
                                <span class="font-mono text-xs font-medium">{{ $row['value'] ?? '' }}</span>
                                <span class="text-xs text-zinc-500">{{ __('server: :value', ['value' => ($row['server_value'] ?? '') === '' ? '—' : $row['server_value']]) }}</span>
                                <flux:spacer />
                                <flux:button size="xs" variant="ghost" icon="arrow-uturn-left" wire:click="follow({{ Js::from($row['key']) }})" wire:confirm="{{ __('Follow the server again for :setting? PHP restarts.', ['setting' => $row['key']]) }}">{{ __('As the server') }}</flux:button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <form wire:submit="save" class="flex flex-wrap items-end gap-2" wire:confirm="{{ __('Write it and restart the PHP of the app now?') }}">
                    <div class="min-w-56 flex-1">
                        <flux:select :label="__('Setting')" size="sm" wire:change="pick($event.target.value)">
                            <flux:select.option value="" :selected="$setting === ''">{{ __('Pick one…') }}</flux:select.option>
                            @foreach ($settings as $row)
                                <flux:select.option value="{{ $row['key'] ?? '' }}" :selected="$setting === ($row['key'] ?? null)">{{ $row['key'] ?? '' }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <div class="w-36"><flux:input wire:model="value" size="sm" class="font-mono" :label="__('Value')" /></div>
                    <flux:button type="submit" size="sm" variant="primary">{{ __('Save') }}</flux:button>
                </form>
                <flux:error name="setting" />
                @if ($setting !== '' && ($about = collect($settings)->firstWhere('key', $setting)['description'] ?? null))
                    <flux:text class="text-xs">{{ $about }}</flux:text>
                @endif
            @endif

            @if ($j !== [])
                <div class="space-y-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-medium">JIT</span>
                        <flux:badge size="sm" :color="! empty($j['enabled']) ? 'green' : 'zinc'">{{ ! empty($j['enabled']) ? __('on') : __('off') }}</flux:badge>
                        @if (! empty($j['enabled']))<span class="font-mono text-xs text-zinc-500">{{ $j['mode'] ?? '' }} · {{ $j['buffer'] ?? '' }}</span>@endif
                        <span class="text-xs text-zinc-500">PHP {{ $j['php'] ?? '' }}</span>
                    </div>
                    @if (! ($j['supported'] ?? true))
                        <flux:text class="text-xs">{{ $j['note'] ?? __('This PHP has no JIT.') }}</flux:text>
                    @elseif (! empty($j['enabled']))
                        <flux:button size="sm" variant="ghost" icon="pause" wire:click="jit(false)" wire:confirm="{{ __('Turn JIT off? PHP restarts.') }}">{{ __('Turn it off') }}</flux:button>
                    @else
                        <div class="flex flex-wrap items-end gap-2">
                            <flux:select wire:model="jitMode" size="sm" class="w-52" :label="__('Compiles')">
                                <flux:select.option value="tracing">{{ __('Busy loops (tracing)') }}</flux:select.option>
                                <flux:select.option value="function">{{ __('Whole functions') }}</flux:select.option>
                            </flux:select>
                            <div class="w-28"><flux:input wire:model="jitBuffer" size="sm" class="font-mono" :label="__('Memory')" /></div>
                            <flux:button size="sm" icon="play" wire:click="jit(true)" wire:confirm="{{ __('Turn JIT on? PHP restarts.') }}">{{ __('Turn it on') }}</flux:button>
                        </div>
                        <flux:text class="text-xs">{{ __('It helps code that computes; most sites wait for their database, and see no difference.') }}</flux:text>
                    @endif
                </div>
            @endif
        </x-cipi.card>
    @endif

    {{-- 422 for an app that is not on Octane: no card at all --}}
    @if ($oc !== [])
        <x-cipi.card icon="rocket-launch" title="Octane" :read="$octane">
            <x-slot:badge>
                <flux:badge size="sm" :color="['ok' => 'green', 'vulnerable' => 'red', 'missing' => 'red'][$oc['state'] ?? ''] ?? 'amber'">{{ ['ok' => __('up to date'), 'vulnerable' => __('known vulnerability'), 'mismatch' => __('two PHP versions'), 'unpinned' => __('not pinned'), 'missing' => __('no FrankenPHP')][$oc['state'] ?? ''] ?? ($oc['state'] ?? '') }}</flux:badge>
            </x-slot:badge>
            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                @foreach ([__('Answers requests') => 'PHP '.($oc['octane_php'] ?? '?'), __('Artisan, cron, workers') => 'PHP '.($oc['php'] ?? '?'), 'FrankenPHP' => $oc['frankenphp'] ?? '?'] as $label => $value)
                    <div><dt class="text-xs text-zinc-500">{{ $label }}</dt><dd class="font-medium">{{ $value }}</dd></div>
                @endforeach
            </dl>
            @if (! empty($oc['fix']['why']))
                <flux:text class="text-xs">{{ $oc['fix']['why'] }} <span class="font-mono">{{ $oc['fix']['command'] ?? '' }}</span></flux:text>
            @endif
            @if ($this->can('octane-restart'))
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button size="sm" icon="arrow-path" wire:click="restartOctane" wire:confirm="{{ __('Restart the Octane workers of the app?') }}">{{ __('Restart Octane') }}</flux:button>
                    @if (! empty($oc['restart_pending']))<span class="text-xs text-amber-700 dark:text-amber-300">{{ __('A newer build waits for a restart.') }}</span>@endif
                </div>
            @endif
        </x-cipi.card>
    @endif
</div>
