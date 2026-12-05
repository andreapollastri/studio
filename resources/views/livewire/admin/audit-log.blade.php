<div class="flex h-full w-full flex-1 flex-col gap-6 max-sm:gap-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Audit log') }}</flux:heading>
            <flux:text class="mt-1 max-w-3xl">
                {{ __('Sign-ins, failed attempts, second factors and single sign-on; every change to the accounts, the projects and the settings, by whom and from where.') }}
                {{ trans_choice('Kept for :count day, then deleted.|Kept for :count days, then deleted.', $retentionDays) }}
                @if ($maskedAddresses){{ __('Addresses are shortened (IPv4 /24, IPv6 /48).') }}@endif
                {{ __('A deleted account leaves a pseudonym behind.') }}
            </flux:text>
        </div>
        <flux:button icon="arrow-down-tray" :href="$exportUrl">{{ __('Export CSV') }}</flux:button>
    </div>

    <div class="grid gap-3 rounded-xl border border-zinc-200 p-4 sm:grid-cols-2 lg:grid-cols-6 dark:border-zinc-700">
        <div class="lg:col-span-2">
            <flux:input wire:model.live.debounce.400ms="search" icon="magnifying-glass" :placeholder="__('Search people, events, subjects')" />
        </div>
        <flux:select wire:model.live="log">
            <flux:select.option value="">{{ __('Access and actions') }}</flux:select.option>
            <flux:select.option value="access">{{ __('Access') }}</flux:select.option>
            <flux:select.option value="actions">{{ __('Actions') }}</flux:select.option>
        </flux:select>
        <flux:select wire:model.live="event">
            <flux:select.option value="">{{ __('Every event') }}</flux:select.option>
            @foreach ($events as $name)
                <flux:select.option :value="$name">{{ $name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="person">
            <flux:select.option value="">{{ __('Everyone') }}</flux:select.option>
            @foreach ($people as $user)
                <flux:select.option :value="(string) $user->id">{{ $user->name }} · {{ $user->email }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:input wire:model.live.debounce.400ms="ip" :placeholder="__('IP address')" />
        <flux:input type="date" wire:model.live="from" :label="__('From')" />
        <flux:input type="date" wire:model.live="to" :label="__('To')" />
        @if ($filtered)
            <div class="flex items-end"><flux:button variant="ghost" icon="x-mark" wire:click="clear">{{ __('Clear filters') }}</flux:button></div>
        @endif
    </div>

    @if ($entries->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700">
            <flux:icon.document-magnifying-glass class="mx-auto size-8 text-zinc-400" />
            <flux:heading class="mt-2">{{ $filtered ? __('Nothing matches these filters') : __('Nothing logged yet') }}</flux:heading>
        </div>
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
            <table class="table-cards w-full text-sm">
                <thead class="bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                    <tr>
                        <th class="px-4 py-2 text-start">{{ __('When') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('Event') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('Who') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('Subject') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('From') }}</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($entries as $entry)
                        @php($failure = str_contains($entry->event, 'failed') || str_contains($entry->event, 'lockout'))
                        <tr wire:key="audit-{{ $entry->id }}">
                            <td class="px-4 py-2 whitespace-nowrap text-xs" data-cell="wide" title="{{ $entry->created_at?->toIso8601String() }}">
                                {{ $entry->created_at?->format('Y-m-d H:i:s') }}
                                <div class="text-zinc-500">{{ $entry->created_at?->diffForHumans() }}</div>
                            </td>
                            <td class="px-4 py-2" data-cell="main">
                                <button type="button" wire:click="filterBy('event', @js($entry->event))" class="cursor-pointer">
                                    <flux:badge size="sm" :color="$failure ? 'red' : ($entry->log === 'access' ? 'sky' : 'zinc')" class="font-mono">{{ $entry->event }}</flux:badge>
                                </button>
                            </td>
                            <td class="px-4 py-2 text-xs" data-cell="wide" data-label="{{ __('Who') }}">
                                @if ($entry->actor_id)
                                    <button type="button" class="cursor-pointer hover:underline" wire:click="filterBy('person', @js((string) $entry->actor_id))">{{ $entry->actor_label }}</button>
                                @else
                                    <span class="text-zinc-500">{{ $entry->actor_label ?? __('system') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-xs" data-cell="wide" data-label="{{ __('Subject') }}">
                                @if ($entry->subject_label)
                                    {{ $entry->subject_label }}
                                    <span class="text-zinc-500">{{ $entry->subject_type ? class_basename($entry->subject_type) : '' }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2 font-mono text-xs" data-cell="wide" data-label="{{ __('From') }}">
                                @if ($entry->ip_address)
                                    <button type="button" class="cursor-pointer hover:underline" wire:click="filterBy('ip', @js($entry->ip_address))">{{ $entry->ip_address }}</button>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-end" data-cell="actions">
                                <flux:button size="xs" variant="ghost" icon="eye" wire:click="show({{ $entry->id }})" :tooltip="__('Details')" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $entries->links() }}
    @endif

    <flux:modal name="audit-entry" variant="flyout" wire:model.self="showEntry" class="w-full max-w-lg">
        @if ($opened)
            <div class="space-y-4">
                <div>
                    <flux:heading size="lg" class="font-mono">{{ $opened->event }}</flux:heading>
                    <flux:text>{{ $opened->created_at?->toIso8601String() }} · {{ $opened->log === 'access' ? __('Access') : __('Actions') }}</flux:text>
                </div>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                    <dt class="text-zinc-500">{{ __('Who') }}</dt><dd>{{ $opened->actor_label ?? __('system') }}</dd>
                    <dt class="text-zinc-500">{{ __('Subject') }}</dt><dd>{{ $opened->subject_label ?? '—' }} @if ($opened->subject_type)<span class="text-zinc-500">({{ class_basename($opened->subject_type) }})</span>@endif</dd>
                    <dt class="text-zinc-500">{{ __('IP address') }}</dt><dd class="font-mono">{{ $opened->ip_address ?? '—' }}</dd>
                    <dt class="text-zinc-500">{{ __('Browser') }}</dt><dd class="break-all text-xs">{{ $opened->user_agent ?? '—' }}</dd>
                </dl>
                @if (filled($opened->properties))
                    <pre class="max-h-96 overflow-auto rounded-lg bg-zinc-50 p-3 text-xs dark:bg-zinc-800">{{ json_encode($opened->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                @endif
            </div>
        @endif
    </flux:modal>
</div>
