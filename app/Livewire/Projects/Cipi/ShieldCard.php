<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;

/** What nginx refuses before the app sees it, and what it refused in the last requests. */
#[Lazy]
class ShieldCard extends Card
{
    public string $only = '';

    protected function allowed(): bool
    {
        return $this->can('shield');
    }

    public function harden(): void
    {
        $this->start('shield', __('Harden (Shield)'), fn () => $this->app()->start(Feature::Shield, 'POST', '/harden'), ['change' => 'harden']);
    }

    /** What happens to a request that looks like an attack: off, detect (noted, let through) or block. */
    public function waf(string $mode): void
    {
        abort_unless(in_array($mode, ['off', 'detect', 'block'], true), 422);

        $this->start('shield', __('Attacks: :mode', ['mode' => self::modes()[$mode]]), fn () => $this->app()->start(Feature::Shield, 'PUT', '', ['rules' => ['waf' => ['mode' => $mode]]]), ['waf' => $mode]);
    }

    /** @return array<string, string> */
    public static function modes(): array
    {
        return ['off' => __('not checked'), 'detect' => __('noted only'), 'block' => __('refused')];
    }

    public function render(): View
    {
        $read = $this->load(Feature::Shield);
        $only = in_array($this->only, ['blocked', 'would-block', 'flagged'], true) ? $this->only : null;

        return view('livewire.projects.cipi.shield-card', [
            'read' => $read,
            'events' => isset($read['data']) ? $this->load(Feature::WafEvents, array_filter(['limit' => 50, 'action' => $only])) : [],
        ]);
    }
}
