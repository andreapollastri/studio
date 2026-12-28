@props(['tasks'])

<ul {{ $attributes->class('space-y-1 text-xs') }}>
    @foreach ($tasks as $task)
        <li class="flex items-start gap-2">
            @if ($task['status'] === 'completed')
                <flux:icon.check-circle variant="micro" class="mt-0.5 size-3.5 shrink-0 text-emerald-600" />
            @elseif ($task['status'] === 'in_progress')
                <span class="mt-1 flex size-3.5 shrink-0 items-start justify-center"><span class="size-2 animate-pulse rounded-full bg-sky-500"></span></span>
            @else
                <span class="mt-0.5 size-3.5 shrink-0 rounded-full border border-zinc-300 dark:border-zinc-600"></span>
            @endif
            <span @class(['min-w-0', 'text-zinc-400 line-through' => $task['status'] === 'completed', 'font-medium text-zinc-800 dark:text-zinc-100' => $task['status'] === 'in_progress', 'text-zinc-600 dark:text-zinc-300' => $task['status'] === 'pending'])>{{ $task['content'] }}</span>
        </li>
    @endforeach
</ul>
