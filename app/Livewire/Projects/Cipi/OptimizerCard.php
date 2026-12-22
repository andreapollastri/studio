<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;

/** The rules that change the app's pages on their way to the visitors: what is applied, on, off, and back. */
#[Lazy]
class OptimizerCard extends Card
{
    protected function allowed(): bool
    {
        return $this->can('optimizer');
    }

    public function turn(bool $on): void
    {
        $this->start('optimizer', $on ? __('Optimizer on') : __('Optimizer off'), fn () => $this->app()->start(Feature::Optimizer, 'PUT', '', ['enabled' => $on]), ['enabled' => $on]);
    }

    /** The optimizer.json as it is on the server now. */
    public function apply(): void
    {
        $this->start('optimizer', __('Apply optimizer.json'), fn () => $this->app()->start(Feature::Optimizer, 'PUT', '/rules'), ['apply' => true]);
    }

    public function back(int $version): void
    {
        $this->start('optimizer', __('Optimizer back to version :version', ['version' => $version]), fn () => $this->app()->start(Feature::Optimizer, 'POST', '/rollback', ['version' => max(1, $version)]), ['version' => $version]);
    }

    public function render(): View
    {
        $read = $this->load(Feature::Optimizer);

        return view('livewire.projects.cipi.optimizer-card', [
            'read' => $read,
            'versions' => isset($read['data']) ? $this->load(Feature::Optimizer, under: '/versions') : [],
        ]);
    }
}
