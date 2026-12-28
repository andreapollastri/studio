@php($o = $read['data'] ?? [])
@php($sum = (array) ($o['summary'] ?? []))
@php($list = array_slice(array_values(array_filter((array) data_get($versions, 'data.versions', []), fn ($v) => is_array($v) && is_numeric($v['version'] ?? null))), 0, 5))
<x-cipi.card icon="sparkles" :title="__('Optimizer')" :read="$read" :about="__('Rules that change the pages on their way to the visitors, without touching the app: titles and descriptions, redirects, translations, faster loading. They live in the optimizer.json of the app\'s home.')">
    <x-slot:badge>
        @if ($o !== [])<flux:badge size="sm" :color="! empty($o['enabled']) ? 'green' : 'zinc'">{{ ! empty($o['enabled']) ? __('on') : __('off') }}</flux:badge>@endif
    </x-slot:badge>
    @if (empty($o['has_file']) && $sum === [])
        <flux:text class="text-sm">{{ __('No optimizer.json yet. A chat can write one, or start from the example on the server: cipi optimizer :app init.', ['app' => $o['app'] ?? '']) }}</flux:text>
    @else
        <flux:text class="text-sm">{{ implode(' · ', array_filter([
            trans_choice(':count rule|:count rules', (int) ($sum['rules'] ?? 0)),
            (int) ($sum['redirects'] ?? 0) > 0 ? trans_choice(':count redirect|:count redirects', (int) $sum['redirects']) : null,
            ($languages = array_filter((array) ($sum['languages'] ?? []), 'is_string')) !== [] ? __('translated into :languages', ['languages' => strtoupper(implode(', ', $languages))]) : null,
            ($faster = array_filter((array) ($sum['performance'] ?? []), 'is_string')) !== [] ? __('performance: :list', ['list' => implode(', ', $faster)]) : null,
        ])) }}</flux:text>
        <div class="flex flex-wrap gap-2">
            @if (! empty($o['has_file']))
                <flux:button size="sm" icon="document-arrow-down" wire:click="apply" wire:confirm="{{ __('Apply the optimizer.json of the server now? The visitors get the pages as it says.') }}">{{ __('Apply the file') }}</flux:button>
            @endif
            @if (! empty($o['enabled']))
                <flux:button size="sm" variant="ghost" icon="pause" wire:click="turn(false)" wire:confirm="{{ __('Turn the Optimizer off? The app answers as it always did; the rules are kept.') }}">{{ __('Turn it off') }}</flux:button>
            @else
                <flux:button size="sm" variant="ghost" icon="play" wire:click="turn(true)" wire:confirm="{{ __('Turn the Optimizer on?') }}">{{ __('Turn it on') }}</flux:button>
            @endif
        </div>
    @endif
    @if (count($list) > 1)
        <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 text-xs dark:divide-zinc-700 dark:border-zinc-700">
            @foreach ($list as $version)
                @php($current = (int) $version['version'] === (int) data_get($versions, 'data.current', $o['version'] ?? 0))
                <li class="flex items-center gap-3 px-3 py-1.5" wire:key="version-{{ $version['version'] }}">
                    <span class="font-mono">#{{ $version['version'] }}</span>
                    <span class="text-zinc-500">{{ empty($version['applied_at']) ? '' : rescue(fn () => \Illuminate\Support\Carbon::parse($version['applied_at'])->diffForHumans(), '', false) }}</span>
                    <flux:spacer />
                    @if ($current)
                        <flux:badge size="sm" color="green">{{ __('applied') }}</flux:badge>
                    @else
                        <flux:button size="xs" variant="ghost" icon="arrow-uturn-left" wire:click="back({{ (int) $version['version'] }})" wire:confirm="{{ __('Apply version :version again?', ['version' => $version['version']]) }}">{{ __('Back to this') }}</flux:button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-cipi.card>
