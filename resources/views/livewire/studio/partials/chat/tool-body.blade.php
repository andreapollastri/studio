{{-- What a tool was given and what it answered (Chat::toolBody): each kind as the thing it is --}}
@php
    use App\Chat\ToolCall;

    $diff = $call->diff();
    $output = $call->shownOutput();
    $error = in_array($call->state(), [ToolCall::FAILED], true);
    $pre = 'max-h-96 overflow-auto whitespace-pre-wrap break-words font-mono text-[11px] leading-[1.55]';
@endphp

@if ($diff !== null)
    <x-studio.edit-diff :diff="$diff" class="max-h-96" />
    @if ($error && $output !== '')
        <pre class="{{ $pre }} border-t border-red-200 bg-red-50 px-3 py-2 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ $output }}</pre>
    @endif
@elseif ($call->command() !== null)
    <div class="bg-zinc-950 text-zinc-100">
        <pre class="{{ $pre }} px-3 py-2"><span class="select-none text-emerald-400">$ </span>{{ $call->command() }}</pre>
        @if ($output !== '')
            <pre @class([$pre, 'border-t border-zinc-800 px-3 py-2', 'text-red-300' => $error, 'text-zinc-300' => ! $error])>{{ $output }}</pre>
        @elseif ($call->state() === ToolCall::DONE)
            <div class="border-t border-zinc-800 px-3 py-1.5 text-zinc-500">{{ __('No output.') }}</div>
        @endif
    </div>
@elseif ($call->tool === 'TodoWrite')
    <x-studio.todos :tasks="$call->todos()" class="px-3 py-2" />
@elseif ($call->plan() !== '')
    <x-studio.prose :text="$call->plan()" class="px-4 py-3" />
@elseif ($call->tool === 'AskUserQuestion')
    <dl class="space-y-2 px-3 py-2">
        @foreach ($call->questions() as $question)
            <div>
                <dt class="text-zinc-500">{{ $question['question'] }}</dt>
                <dd class="font-medium">{{ $question['answer'] ?? __('No answer') }}</dd>
            </div>
        @endforeach
    </dl>
@elseif (! $error && $call->lines() !== null)
    <div class="max-h-96 overflow-auto font-mono text-[11px] leading-[1.55]">
        <table class="w-full min-w-max border-collapse">
            @foreach ($call->lines() as [$number, $text])
                <tr><td class="w-px select-none px-2 text-end tabular-nums text-zinc-400 dark:text-zinc-600">{{ $number }}</td><td class="whitespace-pre pe-3 ps-1 text-zinc-700 dark:text-zinc-300">{{ $text === '' ? ' ' : $text }}</td></tr>
            @endforeach
        </table>
    </div>
@elseif (! $error && in_array($call->tool, ['WebFetch', 'WebSearch', 'Skill', 'TaskOutput'], true) && $output !== '')
    <x-studio.prose :text="$output" class="max-h-96 overflow-auto px-4 py-3" />
@else
    @if ($call->json() !== '' && ! in_array($call->tool, ['Grep', 'Glob', 'LS', 'Read'], true))
        <pre class="{{ $pre }} px-3 py-2 text-zinc-500">{{ $call->json() }}</pre>
    @endif
    @if ($output !== '')
        <pre @class([$pre, 'px-3 py-2', 'border-t border-zinc-200 dark:border-zinc-700' => $call->json() !== '' && ! in_array($call->tool, ['Grep', 'Glob', 'LS', 'Read'], true), 'text-red-700 dark:text-red-300' => $error])>{{ $output }}</pre>
    @endif
@endif
