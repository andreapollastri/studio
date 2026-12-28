@props(['file', 'conversation'])

{{-- A file put next to a message: a picture as a thumbnail that opens full size, anything else by its name --}}
@if (isset($file['file']))
    @php($url = route('studio.conversation.image', ['project' => $conversation->workspace->project, 'conversation' => $conversation, 'file' => $file['file']]))
    <button type="button" x-on:click="$dispatch('studio-shot', { src: @js($url) })" class="overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" title="{{ $file['name'] }}" aria-label="{{ __('Open :name', ['name' => $file['name']]) }}">
        <img src="{{ $url }}" alt="{{ $file['name'] }}" loading="lazy" {{ $attributes->class('h-20 w-auto max-w-[14rem] object-cover') }}>
    </button>
@else
    <span class="flex max-w-[16rem] items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-xs dark:border-zinc-700 dark:bg-zinc-900" title="{{ $file['name'] }}">
        <flux:icon :name="$file['image'] ? 'photo' : 'document'" variant="micro" class="size-3.5 shrink-0 text-zinc-400" />
        <span class="truncate">{{ $file['name'] }}</span>
        <span class="shrink-0 text-zinc-400">{{ \Illuminate\Support\Number::fileSize($file['bytes']) }}</span>
    </span>
@endif
