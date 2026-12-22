@php($s = $read['data'] ?? [])
@php($last = is_array($s['last'] ?? null) ? $s['last'] : null)
@php($list = array_values(array_filter((array) data_get($issues, 'data.issues', []), 'is_array')))
<x-cipi.card icon="bug-ant" :title="__('Security scans')" :read="$read">
    <x-slot:badge>
        @if ($last && ! empty($last['grade']))<flux:badge size="sm" :color="str_starts_with((string) $last['grade'], 'A') ? 'green' : (str_starts_with((string) $last['grade'], 'B') ? 'amber' : 'red')">{{ __('grade :grade', ['grade' => $last['grade']]) }}</flux:badge>@endif
    </x-slot:badge>
    <x-slot:actions>
        @if ($s !== [])
            <flux:dropdown>
                <flux:button size="xs" icon="play" icon:trailing="chevron-down">{{ __('Scan now') }}</flux:button>
                <flux:menu>
                    <flux:menu.item wire:click="scan('quick')">{{ __('Quick: Cipi\'s own checks') }}</flux:menu.item>
                    <flux:menu.item wire:click="scan('standard')">{{ __('Standard: with the scanning engines') }}</flux:menu.item>
                    <flux:menu.item wire:click="scan('deep')">{{ __('Deep: slower, looks further') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        @endif
    </x-slot:actions>

    <flux:text class="text-sm">
        @if ($last)
            {{ __('Last scan :when.', ['when' => empty($last['at']) ? '' : rescue(fn () => \Illuminate\Support\Carbon::parse(is_numeric($last['at']) ? '@'.$last['at'] : $last['at'])->diffForHumans(), '', false)]) }}
        @else
            {{ __('Never scanned.') }}
        @endif
        {{ ! empty($s['enabled']) ? (['daily' => __('Cipi scans it every day.'), 'weekly' => __('Cipi scans it every week.'), 'monthly' => __('Cipi scans it every month.')][$s['schedule'] ?? ''] ?? '') : __('Cipi does not scan it by itself.') }}
    </flux:text>

    @if ($s !== [])
        <flux:select wire:model.live="status" size="sm" class="w-56" :label="__('Issues')">
            <flux:select.option value="">{{ __('open and known') }}</flux:select.option>
            <flux:select.option value="fixed">{{ __('fixed') }}</flux:select.option>
            <flux:select.option value="false_positive">{{ __('not a problem') }}</flux:select.option>
            <flux:select.option value="all">{{ __('all') }}</flux:select.option>
        </flux:select>
    @endif
    @if (isset($issues['note']) || isset($issues['error']))
        <flux:text class="text-xs">{{ $issues['note'] ?? $issues['error'] }}</flux:text>
    @elseif ($list === [])
        <flux:text class="text-xs">{{ $last ? __('Nothing here.') : __('What a scan finds shows here.') }}</flux:text>
    @else
        <ul class="max-h-[32rem] divide-y divide-zinc-200 overflow-auto rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @foreach ($list as $issue)
                @php($code = (string) ($issue['code'] ?? ''))
                <li wire:key="issue-{{ $code }}">
                    <details class="group">
                        <summary class="flex cursor-pointer items-center gap-2 px-3 py-2">
                            <flux:badge size="sm" :color="['critical' => 'red', 'high' => 'red', 'medium' => 'amber'][$issue['severity'] ?? ''] ?? 'zinc'">{{ __((string) ($issue['severity'] ?? '?')) }}</flux:badge>
                            <span class="min-w-0 flex-1 truncate group-open:whitespace-normal">{{ $issue['title'] ?? $code }}</span>
                            @if (($issue['status'] ?? 'open') !== 'open')<span class="shrink-0 text-xs text-zinc-500">{{ ['ack' => __('known'), 'fixed' => __('fixed'), 'false_positive' => __('not a problem')][$issue['status']] ?? $issue['status'] }}</span>@endif
                        </summary>
                        <div class="space-y-2 px-3 pb-3 text-xs">
                            @if (! empty($issue['evidence']))<pre class="max-h-40 overflow-auto rounded-lg bg-zinc-950 p-2 font-mono text-[11px] leading-snug whitespace-pre-wrap text-zinc-100">{{ is_scalar($issue['evidence']) ? $issue['evidence'] : json_encode($issue['evidence'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>@endif
                            @if (! empty($issue['remedy']) && is_scalar($issue['remedy']))<div><span class="text-zinc-500">{{ __('What to do') }}:</span> {{ $issue['remedy'] }}</div>@endif
                            @if (! empty($issue['note']) && is_scalar($issue['note']))<div><span class="text-zinc-500">{{ __('Note') }}:</span> {{ $issue['note'] }}</div>@endif
                            <div class="flex flex-wrap items-center gap-1">
                                <span class="font-mono text-zinc-500">{{ $code }}</span>
                                <flux:spacer />
                                @if (in_array($issue['status'] ?? 'open', ['open', 'ack'], true))
                                    <flux:button size="xs" variant="ghost" wire:click="mark({{ Js::from($code) }}, 'fixed')">{{ __('Fixed') }}</flux:button>
                                    @if (($issue['status'] ?? 'open') === 'open')<flux:button size="xs" variant="ghost" wire:click="mark({{ Js::from($code) }}, 'ack')">{{ __('Known, for now') }}</flux:button>@endif
                                    <flux:button size="xs" variant="ghost" wire:click="mark({{ Js::from($code) }}, 'false-positive')">{{ __('Not a problem') }}</flux:button>
                                @else
                                    <flux:button size="xs" variant="ghost" wire:click="mark({{ Js::from($code) }}, 'reopen')">{{ __('Open again') }}</flux:button>
                                @endif
                            </div>
                        </div>
                    </details>
                </li>
            @endforeach
        </ul>
    @endif
</x-cipi.card>
