@php($k = $key['data'] ?? [])
@php($w = $webhook['data'] ?? [])
<div class="grid gap-5 lg:grid-cols-2">
    <x-cipi.card icon="key" :title="__('Deploy key')" :read="$key" :about="empty($k['public_key']) ? null : __('The server reads the repository with this key.')">
        <x-slot:badge>
            @if (! empty($k['public_key']) && ! empty($k['needed']))
                <flux:badge size="sm" :color="! empty($k['registered']) ? 'green' : 'zinc'">{{ ! empty($k['registered']) ? __('on :provider', ['provider' => $k['provider_label'] ?? __('the repository')]) : __('added by hand') }}</flux:badge>
            @endif
        </x-slot:badge>
        @if (empty($k['public_key']))
            <flux:text class="text-sm">{{ __('This app has no deploy key: its repository is public, or it has none.') }}</flux:text>
        @else
            <div class="flex items-start gap-2 rounded-lg bg-zinc-50 p-2 dark:bg-zinc-800/60">
                <span class="min-w-0 flex-1 font-mono text-xs break-all">{{ $k['public_key'] }}</span>
                <flux:button size="xs" variant="ghost" icon="clipboard" x-on:click="navigator.clipboard.writeText({{ Js::from($k['public_key']) }}); $flux.toast({ text: {{ Js::from(__('Copied.')) }} })" :aria-label="__('Copy the key')" />
            </div>
            <div class="text-xs break-all text-zinc-500">{{ $k['fingerprint'] ?? '' }}@if (! empty($k['repository'])) · {{ $k['repository'] }}@endif</div>
            @if ($manual)
                <flux:callout variant="warning" icon="information-circle">
                    <flux:callout.text>{{ __('The Git provider did not let the server change the repository\'s keys. The key can be made anyway: you then add it to the repository yourself, and deploys fail until you have.') }}</flux:callout.text>
                </flux:callout>
                <flux:button size="sm" icon="key" wire:click="newKey(true)" wire:confirm="{{ __('Make the key without telling the Git provider? Deploys fail until you add it to the repository.') }}">{{ __('Make it, I add it myself') }}</flux:button>
            @else
                <flux:button size="sm" icon="arrow-path" wire:click="newKey" wire:confirm="{{ __('Make a new deploy key in place of this one? Other places that use the old one stop reading the repository.') }}">{{ __('New key') }}</flux:button>
            @endif
        @endif
    </x-cipi.card>

    <x-cipi.card icon="bolt" :title="__('Webhook')" :read="$webhook">
        <x-slot:badge>
            @if (! empty($w['available']))
                <flux:badge size="sm" :color="empty($w['ready']) ? 'amber' : (! empty($w['auto']) ? 'green' : 'zinc')">{{ empty($w['ready']) ? __('not ready') : (! empty($w['auto']) ? __('a push deploys') : __('deploys by hand')) }}</flux:badge>
            @endif
        </x-slot:badge>
        @if (empty($w['available']))
            <flux:text class="text-sm">{{ $w['reason'] ?? __('This app has no webhook.') }}</flux:text>
        @else
            <flux:text class="text-sm">{{ ! empty($w['auto']) ? __('A push to :branch deploys the app by itself.', ['branch' => $w['branch'] ?? __('the branch')]) : __('A push to :branch does nothing: somebody deploys by hand.', ['branch' => $w['branch'] ?? __('the branch')]) }}</flux:text>
            @if (! empty($w['needs']))
                <flux:callout variant="warning" icon="information-circle"><flux:callout.text>{{ $w['needs'] }}</flux:callout.text></flux:callout>
            @elseif (array_key_exists('in_sync', $w) && $w['in_sync'] === false)
                <flux:callout variant="warning" icon="information-circle"><flux:callout.text>{{ __('The Git provider still calls another address: put the webhook on it again.') }}</flux:callout.text></flux:callout>
            @endif
            <dl class="space-y-2 text-xs">
                <div>
                    <dt class="text-zinc-500">{{ __('Address') }}</dt>
                    <dd class="font-mono break-all">{{ $w['url'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">{{ __('Secret') }}</dt>
                    <dd class="flex items-center gap-2">
                        <span class="min-w-0 font-mono break-all">{{ $secret ? ($w['token'] ?? '—') : '••••••••' }}</span>
                        <flux:button size="xs" variant="ghost" :icon="$secret ? 'eye-slash' : 'eye'" wire:click="showSecret" :aria-label="$secret ? __('Hide') : __('Show')" />
                    </dd>
                </div>
            </dl>
            <div class="flex flex-wrap gap-2">
                @if (! empty($w['auto']))
                    <flux:button size="sm" icon="pause" wire:click="auto(false)">{{ __('Stop deploying on push') }}</flux:button>
                @else
                    <flux:button size="sm" icon="play" wire:click="auto(true)" wire:confirm="{{ __('Deploy at every push to :branch?', ['branch' => $w['branch'] ?? __('the branch')]) }}">{{ __('Deploy on push') }}</flux:button>
                @endif
                <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="newSecret" wire:confirm="{{ __('Make a new secret? Where the server cannot tell the Git provider by itself, pushes stop deploying until you write it there.') }}">{{ __('New secret') }}</flux:button>
                <flux:button size="sm" variant="ghost" icon="cloud-arrow-up" wire:click="registerAgain" wire:confirm="{{ __('Put the webhook on the Git provider again?') }}">{{ __('Register it again') }}</flux:button>
            </div>
        @endif
    </x-cipi.card>
</div>
