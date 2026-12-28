@php($s = $read['data'] ?? [])
@php($mode = (string) data_get($s, 'waf.mode', 'off'))
@php($modes = \App\Livewire\Projects\Cipi\ShieldCard::modes())
@php($list = array_values(array_filter((array) data_get($events, 'data.events', []), 'is_array')))
<x-cipi.card icon="shield-check" title="Shield" :read="$read" :about="__('What nginx refuses before the app sees it: too many requests, private paths, bots and requests that look like attacks.')">
    <x-slot:badge>
        @if ($s !== [])<flux:badge size="sm" :color="! empty($s['active']) ? 'green' : 'zinc'">{{ ! empty($s['active']) ? __('on') : __('off') }}</flux:badge>@endif
    </x-slot:badge>
    <x-slot:actions>
        @if ($s !== [])<flux:button size="xs" icon="shield-check" wire:click="harden" wire:confirm="{{ __('Add Shield\'s rules for this kind of app: rate limits on the sign-in, private paths closed, scanners refused?') }}">{{ __('Harden') }}</flux:button>@endif
    </x-slot:actions>

    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            __('Request limits') => count((array) ($s['rate'] ?? [])),
            __('Address rules') => count((array) ($s['ip'] ?? [])),
            __('Paths closed') => count((array) ($s['block'] ?? [])),
            __('Bots refused') => count((array) data_get($s, 'bots.lists', [])) + count((array) data_get($s, 'bots.custom', [])),
        ] as $label => $count)
            <div><dt class="text-xs text-zinc-500">{{ $label }}</dt><dd class="font-medium tabular-nums">{{ $count }}</dd></div>
        @endforeach
    </dl>

    <div class="space-y-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
        <div class="flex flex-wrap items-center gap-2">
            <span class="font-medium">{{ __('Attacks') }}</span>
            <flux:badge size="sm" :color="['block' => 'green', 'detect' => 'amber'][$mode] ?? 'zinc'">{{ $modes[$mode] ?? $mode }}</flux:badge>
            <flux:spacer />
            @foreach (['detect' => __('Note them'), 'block' => __('Refuse them'), 'off' => __('Do not check')] as $value => $label)
                @if ($value !== $mode)
                    <flux:button size="xs" variant="ghost" wire:key="waf-{{ $value }}" wire:click="waf('{{ $value }}')" wire:confirm="{{ ['detect' => __('Note the requests that look like attacks and let them through?'), 'block' => __('Refuse the requests that look like attacks? Look first at what would have been refused: a real visitor may be among them.'), 'off' => __('Stop checking the requests for attacks?')][$value] }}">{{ $label }}</flux:button>
                @endif
            @endforeach
        </div>
        @if (is_array($day = data_get($s, 'waf.last_24h')))
            <flux:text class="text-xs">{{ __('In 24 hours: :blocked refused, :would would have been, :flagged suspicious.', ['blocked' => (int) ($day['blocked'] ?? 0), 'would' => (int) ($day['would_block'] ?? 0), 'flagged' => (int) ($day['flagged'] ?? 0)]) }}</flux:text>
        @endif
    </div>

    @if ($mode !== 'off')
        <div class="space-y-2">
            <flux:select wire:model.live="only" size="sm" class="w-56" :label="__('The last ones')">
                <flux:select.option value="">{{ __('all') }}</flux:select.option>
                <flux:select.option value="blocked">{{ __('refused') }}</flux:select.option>
                <flux:select.option value="would-block">{{ __('would be refused') }}</flux:select.option>
                <flux:select.option value="flagged">{{ __('suspicious') }}</flux:select.option>
            </flux:select>
            @if (isset($events['note']) || isset($events['error']))
                <flux:text class="text-xs">{{ $events['note'] ?? $events['error'] }}</flux:text>
            @elseif ($list === [])
                <flux:text class="text-xs">{{ __('Nothing here.') }}</flux:text>
            @else
                <ul class="max-h-80 divide-y divide-zinc-200 overflow-auto rounded-lg border border-zinc-200 text-xs dark:divide-zinc-700 dark:border-zinc-700">
                    @foreach ($list as $event)
                        <li class="px-3 py-1.5" wire:key="event-{{ $event['id'] ?? $loop->index }}">
                            <div class="flex flex-wrap items-center gap-x-2">
                                <flux:badge size="sm" :color="['blocked' => 'red', 'would-block' => 'amber'][$event['action'] ?? ''] ?? 'zinc'">{{ ['blocked' => __('refused'), 'would-block' => __('would be refused'), 'flagged' => __('suspicious')][$event['action'] ?? ''] ?? ($event['action'] ?? '') }}</flux:badge>
                                <span class="min-w-0 truncate font-mono" title="{{ $event['uri'] ?? '' }}">{{ $event['method'] ?? '' }} {{ $event['uri'] ?? '' }}</span>
                                <flux:spacer />
                                <span class="font-mono text-zinc-500">{{ $event['ip'] ?? '' }}</span>
                                <span class="text-zinc-500">{{ empty($event['time']) ? '' : rescue(fn () => \Illuminate\Support\Carbon::parse($event['time'])->diffForHumans(short: true), '', false) }}</span>
                            </div>
                            @if ($why = data_get($event, 'rules.0.msg'))<div class="mt-0.5 text-zinc-500">{{ $why }}</div>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
</x-cipi.card>
