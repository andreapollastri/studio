@php($now = $status['data'] ?? [])
@php($watch = $health['data'] ?? [])
@php($checks = array_filter((array) ($now['checks'] ?? []), 'is_array'))
<x-cipi.card icon="heart" :title="__('Right now')" :read="$status">
    <x-slot:badge>
        @if ($now !== [])
            @php($crit = (int) data_get($now, 'summary.crit', 0))
            @php($warn = (int) data_get($now, 'summary.warn', 0))
            <flux:badge size="sm" :color="$crit > 0 ? 'red' : ($warn > 0 ? 'amber' : 'green')" :icon="$crit + $warn > 0 ? 'exclamation-triangle' : 'check'">{{ $crit > 0 ? trans_choice(':count problem|:count problems', $crit) : ($warn > 0 ? trans_choice(':count warning|:count warnings', $warn) : __('all well')) }}</flux:badge>
        @endif
    </x-slot:badge>
    <x-slot:actions>
        @if ($this->can('health') && ! empty($watch['enabled']))
            <flux:button size="xs" icon="signal" wire:click="check">{{ __('Check now') }}</flux:button>
        @endif
    </x-slot:actions>

    @if ($checks !== [])
        <ul class="space-y-1.5">
            @foreach ($checks as $check)
                <li class="flex items-start gap-2" wire:key="check-{{ $loop->index }}">
                    <flux:icon :name="['crit' => 'x-circle', 'warn' => 'exclamation-triangle'][$check['level'] ?? ''] ?? 'information-circle'" variant="micro" @class(['mt-0.5 size-4 shrink-0', 'text-red-500' => ($check['level'] ?? '') === 'crit', 'text-amber-500' => ($check['level'] ?? '') === 'warn', 'text-zinc-400' => ! in_array($check['level'] ?? '', ['crit', 'warn'], true)]) />
                    <span class="min-w-0">{{ $check['message'] ?? $check['check'] ?? '' }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
        <div>
            <dt class="text-xs text-zinc-500">{{ __('Scheduler') }}</dt>
            <dd>
                @php($scheduler = (string) data_get($now, 'scheduler.state', 'n/a'))
                {{ ['ok' => __('runs every minute'), 'late' => __('late'), 'failing' => __('fails'), 'waiting' => __('waits for its first run'), 'off' => __('off'), 'n/a' => __('none')][$scheduler] ?? $scheduler }}
                @if ($last = data_get($now, 'scheduler.last_run'))
                    <span class="text-xs text-zinc-500">· {{ rescue(fn () => \Illuminate\Support\Carbon::parse(is_numeric($last) ? '@'.$last : $last)->diffForHumans(), (string) $last, false) }}</span>
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-xs text-zinc-500">{{ __('Processes') }}</dt>
            <dd class="flex flex-wrap gap-1">
                @forelse (array_filter((array) ($now['processes'] ?? []), 'is_array') as $process)
                    <flux:badge size="sm" :color="in_array(strtolower((string) ($process['state'] ?? '')), ['running', 'active'], true) ? 'green' : 'red'" title="{{ $process['name'] ?? '' }}">{{ $process['role'] ?? $process['name'] ?? '?' }} · {{ strtolower((string) ($process['state'] ?? '?')) }}</flux:badge>
                @empty
                    <span class="text-zinc-500">{{ __('none') }}</span>
                @endforelse
            </dd>
        </div>
        @foreach (array_filter((array) ($now['databases'] ?? []), 'is_array') as $database)
            <div wire:key="database-{{ $loop->index }}">
                <dt class="text-xs text-zinc-500">{{ __('Database') }}</dt>
                <dd><span class="font-mono text-xs">{{ $database['name'] ?? '' }}</span> <span class="text-xs text-zinc-500">{{ implode(' · ', array_filter([$database['engine'] ?? null, \App\Infrastructure\Cipi\CipiApp::size($database['bytes'] ?? null), is_numeric($database['tables'] ?? null) ? trans_choice(':count table|:count tables', (int) $database['tables']) : null])) }}</span></dd>
            </div>
        @endforeach
        @if (is_array($now['valkey'] ?? null))
            <div>
                <dt class="text-xs text-zinc-500">Valkey</dt>
                <dd>{{ ($now['valkey']['reachable'] ?? true) ? __('answers') : __('does not answer') }} <span class="text-xs text-zinc-500">{{ implode(' · ', array_filter([\App\Infrastructure\Cipi\CipiApp::size($now['valkey']['used_memory'] ?? null), is_numeric($now['valkey']['keys'] ?? null) ? trans_choice(':count key|:count keys', (int) $now['valkey']['keys']) : null])) }}</span></dd>
            </div>
        @endif
    </dl>

    @if ($watch !== [])
        <div class="border-t border-zinc-200 pt-3 dark:border-zinc-700">
            @if ($editing)
                <form wire:submit="save" class="flex flex-wrap items-end gap-2">
                    <div class="min-w-56 flex-1"><flux:input wire:model="url" size="sm" class="font-mono text-xs" :label="__('Address the server asks for')" placeholder="https://shop.example.com/up" /></div>
                    <div class="w-28"><flux:input wire:model="expect" size="sm" type="number" min="100" max="599" :label="__('Expects HTTP')" /></div>
                    <flux:button type="submit" size="sm" variant="primary">{{ __('Save') }}</flux:button>
                    <flux:button size="sm" variant="ghost" wire:click="$set('editing', false)">{{ __('Cancel') }}</flux:button>
                </form>
                <flux:text class="mt-2 text-xs">{{ __('Empty: the home page of the app.') }}</flux:text>
            @else
                <div class="flex flex-wrap items-center gap-2">
                    @if (! empty($watch['enabled']))
                        <div class="flex min-w-0 items-start gap-2">
                            <flux:icon :name="($watch['state'] ?? '') === 'down' ? 'x-circle' : 'eye'" variant="micro" @class(['size-4 shrink-0', 'text-red-500' => ($watch['state'] ?? '') === 'down', 'text-zinc-400' => ($watch['state'] ?? '') !== 'down']) />
                            <span class="min-w-0 text-xs text-zinc-500">{{ __('The server asks for') }} <span class="font-mono break-all text-zinc-700 dark:text-zinc-300">{{ $watch['url'] ?? '' }}</span> {{ __('and expects HTTP :code', ['code' => $watch['expect'] ?? 200]) }}@if (! empty($watch['state'])) · {{ $watch['state'] }}@endif</span>
                        </div>
                    @else
                        <span class="text-xs text-zinc-500">{{ __('Nobody watches whether the app answers.') }}</span>
                    @endif
                    <flux:spacer />
                    @if ($this->can('health-set'))
                        <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="edit">{{ empty($watch['enabled']) ? __('Watch it') : __('Change') }}</flux:button>
                        @if (! empty($watch['enabled']))
                            <flux:button size="xs" variant="ghost" icon="eye-slash" wire:click="stop" wire:confirm="{{ __('Stop watching the app? Nobody is told when it does not answer.') }}">{{ __('Stop') }}</flux:button>
                        @endif
                    @endif
                </div>
            @endif
        </div>
    @endif
</x-cipi.card>
