<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;

/** How the app is right now: what is wrong, its processes and databases, the address the server watches. */
#[Lazy]
class HealthCard extends Card
{
    public string $url = '';

    public ?int $expect = 200;

    public bool $editing = false;

    public function edit(): void
    {
        $health = $this->load(Feature::Health)['data'] ?? [];
        $this->url = (string) ($health['url'] ?? '');
        $this->expect = is_numeric($health['expect'] ?? null) ? (int) $health['expect'] : 200;
        $this->editing = true;
    }

    /** Ask for the page now, instead of waiting for the server's next minute. */
    public function check(): void
    {
        $answer = $this->change('health', fn () => $this->app()->change(Feature::Health, 'POST', '/check'), '');

        if ($answer !== null) {
            $got = (string) data_get($answer, 'data.got', '?');
            Flux::toast(variant: data_get($answer, 'data.ok') ? 'success' : 'danger', text: data_get($answer, 'data.ok') ? __('It answers: HTTP :code.', ['code' => $got]) : __('Not as expected: HTTP :code instead of :expected.', ['code' => $got, 'expected' => data_get($answer, 'data.expect', '?')]));
        }
    }

    public function save(): void
    {
        abort_unless($this->can('health-set'), 403);

        $this->validate(['url' => ['nullable', 'url:https,http', 'max:512'], 'expect' => ['required', 'integer', 'min:100', 'max:599']]);

        $saved = $this->change('health-set', fn () => $this->app()->change(Feature::Health, 'PUT', '', array_filter(['url' => trim($this->url), 'expect' => $this->expect])), __('Saved: the server asks for it every minute.'), ['url' => trim($this->url)]);
        $this->editing = $saved === null;
    }

    public function stop(): void
    {
        $this->change('health-set', fn () => $this->app()->change(Feature::Health, 'DELETE'), __('The server no longer watches the app.'));
        $this->editing = false;
    }

    public function render(): View
    {
        return view('livewire.projects.cipi.health-card', [
            'status' => $this->load(Feature::Status, seconds: 15),
            'health' => $this->load(Feature::Health),
        ]);
    }
}
