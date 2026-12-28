@php($r = $read['data'] ?? [])
@php($first = $databases[0] ?? null)
@php($chosen = collect($databases)->firstWhere('name', $database) ?? $first)
<x-cipi.card icon="clock" :title="__('The database as it was')" :read="$read" :about="empty($r['enabled']) ? null : __('Any moment the server still remembers, in a new database beside the one in use: look for what was lost, and copy it back.')">
    <x-slot:badge>
        @if ($r !== [])<flux:badge size="sm" :color="! empty($r['enabled']) ? 'green' : 'zinc'">{{ ! empty($r['enabled']) ? trans_choice('remembers :count day|remembers :count days', (int) ($r['days'] ?? 0)) : __('off') }}</flux:badge>@endif
    </x-slot:badge>
    @if (empty($r['enabled']))
        <flux:text class="text-sm">{{ __('The server does not record the changes of its databases. An administrator turns it on there: cipi db pitr on (it restarts the database once).') }}</flux:text>
    @elseif ($chosen === null)
        <flux:text class="text-sm">{{ __('No database of this app can be brought back yet: the server takes its first copy tonight.') }}</flux:text>
    @else
        <form wire:submit="recover" class="space-y-3" wire:confirm="{{ __('Make a new database with the data as it was then? The one in use is not touched.') }}">
            @if (count($databases) > 1)
                <flux:select wire:model.live="database" size="sm" :label="__('Database')">
                    @foreach ($databases as $row)<flux:select.option value="{{ $row['name'] }}">{{ $row['name'] }}</flux:select.option>@endforeach
                </flux:select>
            @endif
            @if (is_numeric($chosen['from'] ?? null) && is_numeric($chosen['to'] ?? null))
                <flux:text class="text-xs">{{ __('From :from to :to.', ['from' => \Illuminate\Support\Carbon::createFromTimestamp((int) $chosen['from'], config('app.timezone'))->isoFormat('lll z'), 'to' => \Illuminate\Support\Carbon::createFromTimestamp((int) $chosen['to'], config('app.timezone'))->isoFormat('lll z')]) }}</flux:text>
            @endif
            <div class="flex flex-wrap items-end gap-2">
                <div class="w-32"><flux:input wire:model="ago" size="sm" class="font-mono" :label="__('How long ago')" placeholder="2h" /></div>
                <span class="pb-2 text-xs text-zinc-500">{{ __('or') }}</span>
                <div class="w-56"><flux:input wire:model="moment" type="datetime-local" size="sm" :label="__('The moment (server time)')" /></div>
                <flux:button type="submit" size="sm" icon="clock">{{ __('Bring it back') }}</flux:button>
            </div>
            <flux:text class="text-xs">{{ __('Its name, user and password show above when it is ready.') }}</flux:text>
        </form>
    @endif
</x-cipi.card>
