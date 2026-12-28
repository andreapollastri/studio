@props(['text'])

{{-- What an agent wrote, as Markdown (App\Chat\Markdown). Livewire leaves it alone: the browser adds the copy buttons and the colours once (resources/js/chat-prose.js) --}}
<div wire:ignore x-data x-prose {{ $attributes->class('chat-prose prose prose-sm max-w-none break-words dark:prose-invert') }}>{!! \App\Chat\Markdown::html((string) $text) !!}</div>
