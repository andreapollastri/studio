@props([
    'title',
    'description',
])

<div class="flex w-full flex-col gap-2 text-center">
    <h1 class="text-2xl font-bold tracking-tight text-balance text-zinc-900 dark:text-white">{{ $title }}</h1>
    <p class="text-sm text-balance text-zinc-500 dark:text-zinc-400">{{ $description }}</p>
</div>
