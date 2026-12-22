<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;

/** What the live release is made of: every package with its version and licence (a software bill of materials). */
#[Lazy]
class ComponentsCard extends Card
{
    /** A Laravel app with a frontend has over a thousand: the page shows the first that match. */
    private const SHOWN = 100;

    public string $search = '';

    protected function allowed(): bool
    {
        return $this->can('components');
    }

    public function render(): View
    {
        $read = $this->load(Feature::Components, ['format' => 'summary'], seconds: 300);
        $search = mb_strtolower(trim($this->search));
        $found = collect((array) ($read['data']['components'] ?? []))
            ->filter(fn ($component) => is_array($component))
            ->map(fn (array $component) => [...$component, 'label' => ltrim(($component['group'] ?? '').'/'.($component['name'] ?? ''), '/')])
            ->filter(fn (array $component) => $search === '' || str_contains(mb_strtolower($component['label'].' '.implode(' ', array_filter((array) ($component['licenses'] ?? []), 'is_string'))), $search))
            ->values();

        return view('livewire.projects.cipi.components-card', ['read' => $read, 'found' => $found->count(), 'components' => $found->take(self::SHOWN)->all()]);
    }
}
