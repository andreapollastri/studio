<x-cipi.card icon="chart-bar" :title="__('Over time')" :read="$read">
    <x-slot:actions>
        <div class="flex gap-1" role="group" aria-label="{{ __('Period') }}">
            @foreach (['1h' => __('1 hour'), '24h' => __('24 hours'), '7d' => __('7 days'), '30d' => __('30 days')] as $value => $label)
                <flux:button size="xs" :variant="$range === $value ? 'filled' : 'ghost'" :aria-pressed="$range === $value ? 'true' : 'false'" wire:click="show('{{ $value }}')">{{ $label }}</flux:button>
            @endforeach
        </div>
    </x-slot:actions>

    @if ($empty)
        <flux:text class="text-sm">{{ __('The server recorded nothing in this period: its collector may be off (cipi metrics enable).') }}</flux:text>
    @else
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($charts as $name => $chart)
                {{-- a new period is a new chart: Alpine keeps the points it started with --}}
                <x-cipi.spark :series="$chart['series']" :label="$chart['label']" :unit="$chart['unit']" wire:key="spark-{{ $name }}-{{ $range }}-{{ md5($chart['series']->line()) }}" />
            @endforeach
        </div>
        <details class="text-xs">
            <summary class="cursor-pointer text-zinc-500">{{ __('As a table') }}</summary>
            <table class="mt-2 w-full tabular-nums">
                <thead class="text-zinc-500"><tr><th class="py-1 text-start font-normal"></th><th class="py-1 text-end font-normal">{{ __('Now') }}</th><th class="py-1 text-end font-normal">{{ __('On average') }}</th><th class="py-1 text-end font-normal">{{ __('Highest') }}</th></tr></thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($charts as $chart)
                        <tr>
                            <td class="py-1">{{ $chart['label'] }}</td>
                            @foreach ([$chart['series']->last(), $chart['series']->average(), $chart['series']->peak()] as $value)
                                <td class="py-1 text-end">{{ $value === null ? '—' : \Illuminate\Support\Number::format($value, maxPrecision: 2).$chart['unit'] }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </details>
    @endif
</x-cipi.card>
