@php($previews = array_values(array_filter((array) data_get($read, 'data.previews', []), 'is_array')))
@php($domain = data_get($read, 'data.server_domain'))
<div class="space-y-5">
    <x-cipi.card icon="eye" :title="__('Previews')" :read="$read" :about="__('The app on another branch, at an address of its own: to show a change before it is merged. A preview goes when its branch is deleted, unless it is kept.')">
        <x-slot:actions>
            @if ($this->can('previews.@create') && $domain)
                <flux:modal.trigger name="cipi-preview"><flux:button size="xs" icon="plus">{{ __('New preview') }}</flux:button></flux:modal.trigger>
            @endif
        </x-slot:actions>

        @if (! $domain && $previews === [])
            <flux:text class="text-sm">{{ __('Previews need a domain of the server, under which each gets its address: an administrator sets it on the server (cipi server domain set).') }}</flux:text>
        @elseif ($previews === [])
            <flux:text class="text-sm">{{ __('No preview yet.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($previews as $preview)
                    @php($name = (string) ($preview['name'] ?? ''))
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2" wire:key="preview-{{ $name }}">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2"><span class="truncate font-mono text-xs font-medium">{{ $preview['branch'] ?? '' }}</span>@if (! empty($preview['keep']))<flux:badge size="sm">{{ __('kept') }}</flux:badge>@endif</div>
                            @if (str_starts_with((string) ($preview['url'] ?? ''), 'http'))
                                <a href="{{ $preview['url'] }}" target="_blank" rel="noopener" class="text-xs break-all text-zinc-500 hover:underline">{{ $preview['url'] }}</a>
                            @endif
                        </div>
                        <flux:spacer />
                        @if (! empty($preview['created_at']))<span class="text-xs text-zinc-500">{{ rescue(fn () => \Illuminate\Support\Carbon::parse($preview['created_at'])->diffForHumans(), '', false) }}</span>@endif
                        @if (empty($preview['keep']) && $this->can('previews.keep'))
                            <flux:button size="xs" variant="ghost" icon="bookmark" wire:click="keepPreview({{ Js::from($name) }}, true)">{{ __('Keep it') }}</flux:button>
                        @elseif (! empty($preview['keep']) && $this->can('previews.let-go'))
                            <flux:button size="xs" variant="ghost" icon="bookmark-slash" wire:click="keepPreview({{ Js::from($name) }}, false)">{{ __('Let it go') }}</flux:button>
                        @endif
                        @if ($this->can('previews.delete'))
                            <flux:button size="xs" variant="ghost" icon="trash" wire:click="deletePreview({{ Js::from($name) }})" wire:confirm="{{ __('Delete the preview of :branch, its files and its database?', ['branch' => $preview['branch'] ?? $name]) }}" :aria-label="__('Delete')" />
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-cipi.card>

    @if ($this->can('clone'))
        <div class="flex flex-wrap items-center gap-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:icon name="document-duplicate" class="size-5 text-zinc-400" />
            <div class="min-w-0 flex-1">
                <flux:heading size="sm">{{ __('A copy of the app') }}</flux:heading>
                <flux:text class="text-sm">{{ __('Another app on the same server, with this one\'s code, settings and, if you want, its data: a staging that stays.') }}</flux:text>
            </div>
            <flux:modal.trigger name="cipi-clone"><flux:button size="sm" icon="document-duplicate">{{ __('Copy the app') }}</flux:button></flux:modal.trigger>
        </div>

        <flux:modal name="cipi-clone" class="w-full md:w-[32rem]">
            <form wire:submit="copyApp" class="space-y-4">
                <flux:heading size="lg">{{ __('A copy of the app') }}</flux:heading>
                <flux:input wire:model="domain" :label="__('Domain of the copy')" class="font-mono" placeholder="staging.example.com" :description:trailing="__('Point it at the server first, for its certificate.')" />
                <div class="grid gap-3 sm:grid-cols-3">
                    <flux:input wire:model="name" :label="__('Its name')" class="font-mono" :placeholder="__('from the domain')" />
                    <flux:input wire:model="cloneBranch" :label="__('Branch')" class="font-mono" :placeholder="__('the same')" />
                    <flux:input wire:model="env" :label="__('Environment')" class="font-mono" placeholder="staging" />
                </div>
                <flux:checkbox wire:model="withDb" :label="__('With a copy of the database')" :description="__('Real data goes to the copy: leave it out, or anonymize it, when people without access to it will use the copy.')" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Copy the app') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    @if ($this->can('previews.@create'))
        <flux:modal name="cipi-preview" class="w-full md:w-[28rem]">
            <form wire:submit="create" class="space-y-4">
                <flux:heading size="lg">{{ __('New preview') }}</flux:heading>
                <flux:input wire:model="branch" :label="__('Branch')" class="font-mono" placeholder="feature/new-cart" :description:trailing="__('It must be on the repository already.')" />
                <flux:select wire:model="db" :label="__('Its database')">
                    <flux:select.option value="empty">{{ __('New and empty') }}</flux:select.option>
                    <flux:select.option value="copy">{{ __('A copy of the app\'s') }}</flux:select.option>
                    <flux:select.option value="none">{{ __('None (not for Laravel)') }}</flux:select.option>
                </flux:select>
                <flux:checkbox wire:model="keep" :label="__('Keep it when the branch is deleted')" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Create the preview') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
