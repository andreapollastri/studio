<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;

/** The app's own lines in its nginx server block; the server tests them before nginx reads them. */
#[Lazy]
class NginxCard extends Card
{
    public string $config = '';

    public bool $editing = false;

    protected function allowed(): bool
    {
        return $this->can('nginx');
    }

    public function edit(): void
    {
        $this->config = (string) ($this->load(Feature::Nginx, seconds: 0)['data']['config'] ?? '');
        $this->editing = true;
    }

    public function save(): void
    {
        abort_unless($this->can('nginx'), 403);

        $this->validate(['config' => ['nullable', 'string', 'max:32768']]);

        $saved = $this->change('nginx', fn () => $this->app()->change(Feature::Nginx, 'PUT', '', ['config' => $this->config]), __('Saved: nginx answers with it already.'), ['bytes' => strlen($this->config)], 'config');
        $this->editing = $saved === null;
    }

    public function render(): View
    {
        return view('livewire.projects.cipi.nginx-card', ['read' => $this->load(Feature::Nginx)]);
    }
}
