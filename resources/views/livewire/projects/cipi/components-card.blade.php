@php($b = $read['data'] ?? [])
<x-cipi.card icon="queue-list" :title="__('What it is made of')" :read="$read" :about="__('Every package of the live release, as its lock files say (a software bill of materials).')">
    <x-slot:badge>
        @if ($b !== [])<flux:badge size="sm">{{ trans_choice(':count component|:count components', (int) ($b['total'] ?? 0)) }}</flux:badge>@endif
    </x-slot:badge>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-zinc-500">
        @foreach (array_filter((array) ($b['counts'] ?? []), 'is_numeric') as $ecosystem => $count)
            <span><span class="font-medium text-zinc-700 tabular-nums dark:text-zinc-300">{{ $count }}</span> {{ $ecosystem }}</span>
        @endforeach
        @if (! empty($b['release']))<span>{{ __('release :release', ['release' => $b['release']]) }}</span>@endif
    </div>
    <flux:input wire:model.live.debounce.300ms="search" size="sm" icon="magnifying-glass" :placeholder="__('Find a package or a licence')" />
    @if ($components === [])
        <flux:text class="text-xs">{{ __('Nothing here.') }}</flux:text>
    @else
        <div class="max-h-80 overflow-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
            <table class="w-full text-xs">
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($components as $component)
                        <tr wire:key="component-{{ $loop->index }}-{{ $component['label'] }}">
                            <td class="px-3 py-1 font-mono break-all">{{ $component['label'] }}</td>
                            <td class="px-3 py-1 font-mono whitespace-nowrap">{{ $component['version'] ?? '' }}</td>
                            <td class="px-3 py-1 text-zinc-500">{{ implode(', ', array_filter((array) ($component['licenses'] ?? []), 'is_string')) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($found > count($components))
            <flux:text class="text-xs">{{ __('The first :shown of :found: search for the others.', ['shown' => count($components), 'found' => $found]) }}</flux:text>
        @endif
    @endif
</x-cipi.card>
