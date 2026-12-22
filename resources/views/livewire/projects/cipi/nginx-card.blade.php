@php($n = $read['data'] ?? [])
<x-cipi.card icon="code-bracket" :title="__('nginx directives')" :read="$read" :about="__('Lines of the app\'s own in its nginx server block: headers, limits, rewrites, locations. The server tests them first: what nginx refuses changes nothing.')">
    <x-slot:actions>
        @if ($n !== [] && ! $editing)<flux:button size="xs" icon="pencil-square" wire:click="edit">{{ ($n['config'] ?? '') === '' ? __('Write some') : __('Change') }}</flux:button>@endif
    </x-slot:actions>
    @if ($editing)
        <form wire:submit="save" class="space-y-3">
            <flux:textarea wire:model="config" rows="10" class="font-mono text-xs" :aria-label="__('nginx directives')" placeholder="client_max_body_size 512M;&#10;location ^~ /downloads/ {&#10;    expires 1y;&#10;}" />
            <flux:error name="config" />
            <div class="flex gap-2">
                <flux:button type="submit" size="sm" variant="primary" wire:confirm="{{ __('Give these directives to nginx now?') }}">{{ __('Save') }}</flux:button>
                <flux:button size="sm" variant="ghost" wire:click="$set('editing', false)">{{ __('Cancel') }}</flux:button>
            </div>
            <flux:text class="text-xs">{{ __('Empty: none. Reverse proxies and redirects have lists of their own, in All actions.') }}</flux:text>
        </form>
    @elseif (($n['config'] ?? '') !== '')
        <pre class="max-h-80 overflow-auto rounded-lg bg-zinc-950 p-3 font-mono text-[11px] leading-snug whitespace-pre-wrap text-zinc-100">{{ $n['config'] }}</pre>
    @else
        <flux:text class="text-sm">{{ __('None: the app answers as Cipi set it up.') }}</flux:text>
    @endif
</x-cipi.card>
