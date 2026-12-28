{{--
    One feature of a Cipi app: its name, what it shows and what it does. `read` is what the card
    got from the server (App\Livewire\Projects\Cipi\Card::load): a note takes the place of the
    content when this Cipi, or this app, has none of it.
--}}
@props(['icon', 'title', 'about' => null, 'read' => []])
<section {{ $attributes->class('rounded-xl border border-zinc-200 dark:border-zinc-700') }}>
    <div class="flex flex-wrap items-center gap-2 border-b border-zinc-200 px-4 py-2 dark:border-zinc-700">
        <flux:icon :name="$icon" variant="micro" class="size-4 text-zinc-400" />
        <flux:heading size="sm">{{ $title }}</flux:heading>
        {{ $badge ?? '' }}
        <div class="ms-auto flex flex-wrap items-center gap-1">
            {{ $actions ?? '' }}
            <flux:button size="xs" variant="ghost" icon="arrow-path" wire:click="refresh" :aria-label="__('Read it again: :title', ['title' => $title])" />
        </div>
    </div>
    <div class="space-y-4 p-4 text-sm">
        @if (isset($read['note']))
            <flux:text class="text-sm">{{ $read['note'] }}</flux:text>
        @elseif (isset($read['error']))
            <flux:callout variant="warning" icon="exclamation-triangle"><flux:callout.text>{{ $read['error'] }}</flux:callout.text></flux:callout>
        @else
            @if ($about)<flux:text class="text-sm">{{ $about }}</flux:text>@endif
            {{ $slot }}
        @endif
    </div>
</section>
