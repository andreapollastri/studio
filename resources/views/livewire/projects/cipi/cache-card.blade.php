@php($p = $page['data'] ?? [])
@php($o = $object['data'] ?? [])
@php($on = ! empty($p['enabled']))
<div class="space-y-5">
    <x-cipi.card icon="bolt" :title="__('Page cache')" :read="$page" :about="($p['supported'] ?? true) ? __('nginx keeps the pages PHP made and answers with them. Pages that set a cookie or say they are private are never kept; signed-in visitors always reach the app.') : null">
        <x-slot:badge>
            @if ($p !== [] && ($p['supported'] ?? true))<flux:badge size="sm" :color="$on ? 'green' : 'zinc'">{{ $on ? __('on') : __('off') }}</flux:badge>@endif
        </x-slot:badge>
        @if ($p !== [] && ! ($p['supported'] ?? true))
            <flux:text class="text-sm">{{ __('This app makes its pages with a server of its own: it keeps them itself.') }}</flux:text>
        @elseif ($editing)
            <form wire:submit="save" class="space-y-4">
                <div class="grid gap-3 sm:grid-cols-3">
                    <flux:input wire:model="ttl" class="font-mono" :label="__('Keep a page for')" placeholder="10m" :description:trailing="__('30s, 10m, 2h, 1d')" />
                    <flux:input wire:model="size" class="font-mono" :label="__('At most')" placeholder="256m" :description:trailing="__('256m, 1g')" />
                    <flux:select wire:model="storage" :label="__('Kept on')">
                        <flux:select.option value="disk">{{ __('Disk') }}</flux:select.option>
                        <flux:select.option value="memory">{{ __('Memory') }}</flux:select.option>
                    </flux:select>
                </div>
                <flux:textarea wire:model="exclude" rows="3" class="font-mono text-xs" :label="__('Never keep')" placeholder="/cart&#10;/account/*" :description:trailing="__('One path per line; * for what follows.')" />
                <flux:checkbox wire:model="clearOnDeploy" :label="__('Empty it at every deploy')" />
                <div class="flex gap-2">
                    <flux:button type="submit" size="sm" variant="primary">{{ $on ? __('Save') : __('Turn it on') }}</flux:button>
                    <flux:button size="sm" variant="ghost" wire:click="$set('editing', false)">{{ __('Cancel') }}</flux:button>
                </div>
            </form>
        @else
            @if ($on)
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ([__('Pages') => \Illuminate\Support\Number::format((int) ($p['files'] ?? 0)), __('Size') => (\App\Infrastructure\Cipi\CipiApp::size($p['bytes'] ?? 0) ?? '0').' / '.($p['size'] ?? '?'), __('Keeps a page') => $p['ttl'] ?? '?', __('Kept on') => ($p['storage'] ?? 'disk') === 'memory' ? __('memory') : __('disk')] as $label => $value)
                        <div><dt class="text-xs text-zinc-500">{{ $label }}</dt><dd class="font-medium tabular-nums">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                @if (array_key_exists('active', $p) && ! $p['active'])
                    <flux:text class="text-xs text-amber-700 dark:text-amber-300">{{ __('On, but nginx does not use it now: the app is suspended.') }}</flux:text>
                @endif
            @endif
            <div class="flex flex-wrap items-center gap-2">
                @if ($on && $this->can('cache-clear'))
                    <flux:button size="sm" icon="sparkles" wire:click="clear" wire:confirm="{{ __('Delete every page kept? The next visits make them again.') }}">{{ __('Empty it') }}</flux:button>
                @endif
                @if ($this->can('cache'))
                    <flux:button size="sm" :variant="$on ? 'ghost' : 'primary'" :icon="$on ? 'pencil-square' : 'play'" wire:click="edit">{{ $on ? __('Settings') : __('Turn it on') }}</flux:button>
                    @if ($on)
                        <flux:button size="sm" variant="ghost" icon="pause" wire:click="off" wire:confirm="{{ __('Turn the page cache off and delete its pages? PHP then runs at every request.') }}">{{ __('Turn it off') }}</flux:button>
                    @endif
                @endif
            </div>
            @if ($on && $this->can('cache-clear'))
                <form wire:submit="purgePaths" class="space-y-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <flux:textarea wire:model="purge" rows="2" class="font-mono text-xs" :label="__('Only some pages')" placeholder="/&#10;/blog/hello-world" />
                    <flux:button type="submit" size="sm">{{ __('Delete these') }}</flux:button>
                </form>
            @endif
        @endif
    </x-cipi.card>

    {{-- only WordPress has one: any other app would show a card about nothing --}}
    @if (! empty($o['supported']) && (! empty($o['wordpress']) || ! empty($o['enabled'])))
        <x-cipi.card icon="cpu-chip" :title="__('Object cache')" :read="$object" :about="__('What WordPress asks its database again and again, kept in memory: for wp-admin, carts and signed-in visitors, whom the page cache never answers.')">
            <x-slot:badge><flux:badge size="sm" :color="! empty($o['ready']) ? 'green' : (! empty($o['enabled']) ? 'amber' : 'zinc')">{{ ! empty($o['ready']) ? __('on') : (! empty($o['enabled']) ? __('not ready') : __('off')) }}</flux:badge></x-slot:badge>
            @if (! empty($o['enabled']))
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ([__('Memory') => ($o['used_memory'] ?? '0').' / '.($o['memory'] ?? '?'), __('Keys') => \Illuminate\Support\Number::format((int) ($o['keys'] ?? 0)), __('Found') => isset($o['hit_ratio']) ? $o['hit_ratio'].'%' : '—'] as $label => $value)
                        <div><dt class="text-xs text-zinc-500">{{ $label }}</dt><dd class="font-medium tabular-nums">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                @if (empty($o['ready']) && ($o['dropin'] ?? '') === 'none')
                    <flux:text class="text-xs text-amber-700 dark:text-amber-300">{{ __('In WordPress, install Redis Object Cache and enable it: until then nothing is kept.') }}</flux:text>
                @endif
            @endif
            <div class="flex flex-wrap gap-2">
                @if (! empty($o['enabled']) && $this->can('cache-clear'))
                    <flux:button size="sm" icon="sparkles" wire:click="flushObjects" wire:confirm="{{ __('Empty the object cache? WordPress asks its database again for a while.') }}">{{ __('Empty it') }}</flux:button>
                @endif
                @if ($this->can('cache'))
                    @if (! empty($o['enabled']))
                        <flux:button size="sm" variant="ghost" icon="pause" wire:click="objectCache(false)" wire:confirm="{{ __('Turn the object cache off?') }}">{{ __('Turn it off') }}</flux:button>
                    @else
                        <flux:button size="sm" icon="play" wire:click="objectCache(true)" wire:confirm="{{ __('Start a Valkey for this WordPress and write its address in wp-config.php?') }}">{{ __('Turn it on') }}</flux:button>
                    @endif
                @endif
            </div>
        </x-cipi.card>
    @endif
</div>
