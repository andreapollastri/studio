@props(['diff'])

{{-- An edit line by line (App\Chat\Diff), with the file's own line numbers when the agent said them --}}
@php($numbered = collect($diff->rows)->contains(fn (array $row) => $row['old'] !== null || $row['new'] !== null))
<div {{ $attributes->class('overflow-auto font-mono text-[11px] leading-[1.55]') }}>
    <table class="w-full min-w-max border-collapse">
        <tbody>
            @foreach ($diff->rows as $row)
                @if ($row['type'] === 'gap')
                    <tr class="bg-zinc-50 text-zinc-400 dark:bg-zinc-800/50"><td @if ($numbered) colspan="3" @endif class="select-none px-3 leading-4">⋯</td></tr>
                @else
                    <tr @class([
                        'bg-emerald-50 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200' => $row['type'] === 'add',
                        'bg-red-50 text-red-900 dark:bg-red-950/40 dark:text-red-200' => $row['type'] === 'del',
                        'text-zinc-600 dark:text-zinc-400' => $row['type'] === 'same',
                    ])>
                        @if ($numbered)
                            <td class="w-px select-none px-2 text-end tabular-nums text-zinc-400 dark:text-zinc-600">{{ $row['new'] ?? $row['old'] }}</td>
                        @endif
                        <td class="w-px select-none ps-2 text-center" aria-hidden="true">{{ ['add' => '+', 'del' => '−', 'same' => ' '][$row['type']] }}</td>
                        <td class="whitespace-pre pe-3 ps-1">{{ $row['text'] === '' ? ' ' : $row['text'] }}</td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
    @if ($diff->cut)
        <div class="border-t border-zinc-200 px-3 py-1 font-sans text-zinc-500 dark:border-zinc-700">{{ __('The rest of the change is in the Git tab.') }}</div>
    @endif
</div>
