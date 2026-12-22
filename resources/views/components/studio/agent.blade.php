@props(['call', 'result' => null, 'steps', 'results', 'conversation', 'showTools' => false, 'working' => false, 'canChat' => false])

@php
    use App\Chat\ToolCall;
    use App\Models\Message;

    // A subagent's card: what it was asked, how it is doing, what it touched and saw, what it reported.
    $input = (array) ($call->payload['input'] ?? []);
    $task = (array) ($call->payload['task'] ?? []);
    // in the background the call answers at once, only to say it has started: the end comes with the task
    $background = (bool) ($task['background'] ?? $input['run_in_background'] ?? false) || isset($result?->payload['task_ref']);
    $answer = $background ? '' : trim(preg_replace('/^agentId: .*$/m', '', (string) $result?->content) ?? '');
    $tools = $steps->where('kind', Message::KIND_TOOL_USE)->values();

    $status = match (true) {
        in_array($task['status'] ?? null, ['failed', 'error'], true), (bool) ($result?->payload['is_error'] ?? false) => 'failed',
        in_array($task['status'] ?? null, ['stopped', 'killed', 'cancelled'], true) => 'stopped',
        isset($task['finished_at']), $result !== null && ! $background => 'done',
        $working || $background => 'running',
        default => 'stopped',
    };

    $end = match (true) {
        isset($task['finished_at']) => \Illuminate\Support\Carbon::parse($task['finished_at']),
        $result !== null && ! $background => $result->created_at,
        $status === 'running' => now(),
        default => $steps->last()?->created_at ?? $call->created_at,
    };
    $seconds = max(0, (int) $call->created_at->diffInSeconds($end));
    $count = max($tools->count(), (int) ($task['usage']['tools'] ?? 0));
    $tokens = (int) ($task['usage']['tokens'] ?? 0);

    $images = $tools->flatMap(fn (Message $tool) => $results->get($tool->tool_use_id)?->images($conversation) ?? [])->values()->all();
    $latest = $tools->last();
    $latest = $latest === null ? null : ToolCall::of($latest, null, $conversation->root());
    $report = ($task['report'] ?? false) ? (string) ($task['summary'] ?? '') : $answer;
@endphp

<div class="min-w-0 rounded-xl border border-zinc-200 bg-white p-3 shadow-xs dark:border-zinc-700 dark:bg-zinc-900" wire:key="agent-{{ $call->id }}" data-agent="{{ $status }}">
    <div class="flex items-start gap-2.5">
        <div class="mt-0.5 shrink-0">
            @switch($status)
                @case('running') <flux:icon.loading class="size-4 text-sky-600" /> @break
                @case('done') <flux:icon.check-circle variant="mini" class="size-4 text-emerald-600" /> @break
                @case('failed') <flux:icon.x-circle variant="mini" class="size-4 text-red-600" /> @break
                @default <flux:icon.stop-circle variant="mini" class="size-4 text-zinc-400" />
            @endswitch
        </div>
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="truncate text-sm font-medium">{{ $input['description'] ?? __('Subagent') }}</span>
                <flux:badge size="sm" :color="($input['subagent_type'] ?? '') === 'browser-qa' ? 'sky' : 'zinc'" :icon="($input['subagent_type'] ?? '') === 'browser-qa' ? 'globe-alt' : 'cpu-chip'">{{ $input['subagent_type'] ?? 'general-purpose' }}</flux:badge>
                @if ($background)
                    <flux:badge size="sm" color="zinc">{{ __('background') }}</flux:badge>
                @endif
            </div>
            <div class="mt-0.5 flex min-w-0 flex-wrap items-center gap-x-1 text-xs text-zinc-500">
                <span>{{ trans_choice(':count step|:count steps', $count) }}</span>
                <span class="tabular-nums">·
                    @if ($status === 'running')
                        <span wire:key="agent-clock-{{ $call->id }}" x-data="elapsed({{ $seconds }})" x-text="shown">{{ ToolCall::duration($seconds) }}</span>
                    @else
                        {{ ToolCall::duration($seconds) }}
                    @endif
                </span>
                @if ($tokens > 0)
                    <span>· {{ __(':count tokens', ['count' => \Illuminate\Support\Number::abbreviate($tokens, maxPrecision: 1)]) }}</span>
                @endif
                @if ($status === 'running' && $latest)
                    <span class="min-w-0 truncate">· {{ $latest->doing() }} <span class="font-mono text-zinc-400">{{ \Illuminate\Support\Str::limit($latest->subject(), 60) }}</span></span>
                @elseif ($status === 'stopped')
                    <span>· {{ __('stopped') }}</span>
                @endif
            </div>
        </div>
        @if ($canChat && $status === 'running' && isset($task['id']))
            <flux:button size="xs" variant="ghost" icon="stop" wire:click="stopTask(@js($call->tool_use_id))" :tooltip="__('Stop this subagent')" :aria-label="__('Stop this subagent')" />
        @endif
    </div>

    <x-studio.shots :images="array_slice($images, -6)" size="h-24" class="mt-2.5" />

    @if ($steps->isNotEmpty() || filled($input['prompt'] ?? null))
        <details class="mt-2 text-xs" @if ($showTools) open @endif>
            <summary class="cursor-pointer select-none text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300">{{ __('What it did') }}</summary>
            <div class="mt-1.5 space-y-0.5 border-s-2 border-zinc-200 ps-2 dark:border-zinc-700">
                @if (filled($input['prompt'] ?? null))
                    <div class="whitespace-pre-wrap px-1.5 pb-1 text-zinc-500"><span class="font-medium text-zinc-600 dark:text-zinc-300">{{ __('Asked') }}:</span> {{ \Illuminate\Support\Str::limit($input['prompt'], 600) }}</div>
                @endif
                @foreach ($steps as $step)
                    @if ($step->kind === Message::KIND_TOOL_USE)
                        <x-studio.tool :call="ToolCall::of($step, $results->get($step->tool_use_id), $conversation->root(), $status === 'running')" :id="$step->id" :tool-use-id="$step->tool_use_id" />
                    @elseif ($step->kind === Message::KIND_TEXT)
                        <x-studio.prose :text="$step->content" class="px-1.5 text-xs" />
                    @elseif ($step->kind === Message::KIND_THINKING)
                        <div class="whitespace-pre-wrap px-1.5 italic text-zinc-400">{{ \Illuminate\Support\Str::limit((string) $step->content, 400) }}</div>
                    @endif
                @endforeach
            </div>
        </details>
    @endif

    @if ($report !== '')
        <details class="mt-1.5 text-xs" @if ($status === 'done' && $count === 0) open @endif wire:key="agent-report-{{ $call->id }}">
            <summary class="cursor-pointer select-none text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300">{{ __('Report') }}</summary>
            <x-studio.prose :text="$report" class="mt-1.5" />
        </details>
    @elseif (filled($task['summary'] ?? null) && $status !== 'running')
        <div class="mt-1.5 text-xs text-zinc-500">{{ $task['summary'] }}</div>
    @endif
</div>
