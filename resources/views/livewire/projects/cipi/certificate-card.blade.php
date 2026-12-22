@php($c = $read['data'] ?? [])
@php($days = is_numeric($c['days_left'] ?? null) ? (int) $c['days_left'] : null)
<x-cipi.card icon="lock-closed" :title="__('Certificate')" :read="$read">
    <x-slot:badge>
        @if ($c !== [])<flux:badge size="sm" :color="empty($c['installed']) ? 'zinc' : ($days !== null && $days < 0 ? 'red' : ($days !== null && $days <= 30 ? 'amber' : 'green'))">{{ empty($c['installed']) ? 'Let\'s Encrypt' : __('your own') }}</flux:badge>@endif
    </x-slot:badge>
    @if (! empty($c['installed']))
        <dl class="space-y-1 text-xs">
            @foreach (array_filter([
                __('For') => implode(', ', array_filter((array) ($c['names'] ?? []), 'is_string')),
                __('Issued by') => ! empty($c['self_signed']) ? __('itself: browsers do not trust it') : ($c['issuer'] ?? null),
                __('Until') => empty($c['expires_at']) ? ($c['not_after'] ?? null) : rescue(fn () => \Illuminate\Support\Carbon::parse($c['expires_at'])->isoFormat('LL'), $c['expires_at'], false),
            ]) as $label => $value)
                <div class="flex justify-between gap-3"><dt class="shrink-0 text-zinc-500">{{ $label }}</dt><dd class="min-w-0 text-end break-words">{{ $value }}</dd></div>
            @endforeach
        </dl>
        @if ($days !== null && $days <= 30)
            <flux:callout variant="warning" icon="exclamation-triangle"><flux:callout.text>{{ $days < 0 ? __('It has expired: browsers warn the visitors.') : trans_choice('It expires in :count day, and Cipi cannot renew it: install the next one.|It expires in :count days, and Cipi cannot renew it: install the next one.', $days) }}</flux:callout.text></flux:callout>
        @endif
    @else
        <flux:text class="text-sm">{{ __('Cipi gets a certificate from Let\'s Encrypt and renews it by itself. Install one of your own only when somebody asks for it: you then renew it by hand.') }}</flux:text>
    @endif
    @if ($editing)
        <form wire:submit="install" class="space-y-3 border-t border-zinc-200 pt-3 dark:border-zinc-700" autocomplete="off">
            <flux:textarea wire:model="certificate" rows="4" class="font-mono text-xs" :label="__('Certificate (PEM), its chain after it')" placeholder="-----BEGIN CERTIFICATE-----" />
            <flux:textarea wire:model="privateKey" rows="4" class="font-mono text-xs" :label="__('Private key (PEM, without a passphrase)')" placeholder="-----BEGIN PRIVATE KEY-----" :description:trailing="__('It goes to the server and is kept nowhere else.')" spellcheck="false" autocomplete="off" />
            <flux:textarea wire:model="chain" rows="2" class="font-mono text-xs" :label="__('Chain, when it came in a file of its own')" />
            <div class="flex gap-2">
                <flux:button type="submit" size="sm" variant="primary">{{ __('Install it') }}</flux:button>
                <flux:button size="sm" variant="ghost" x-on:click="$wire.privateKey = ''; $wire.set('editing', false)">{{ __('Cancel') }}</flux:button>
            </div>
        </form>
    @else
        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" icon="arrow-up-tray" wire:click="$set('editing', true)">{{ empty($c['installed']) ? __('Install one of your own') : __('Install the next one') }}</flux:button>
            @if (! empty($c['installed']))
                <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" wire:click="remove" wire:confirm="{{ __('Take your certificate away and go back to Let\'s Encrypt\'s?') }}">{{ __('Back to Let\'s Encrypt') }}</flux:button>
            @endif
        </div>
    @endif
</x-cipi.card>
