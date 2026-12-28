<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Lazy;

/** The app on other branches, each at an address of its own, and a copy of it on another domain. */
#[Lazy]
class PreviewsCard extends Card
{
    public string $branch = '';

    public string $db = 'empty';

    public bool $keep = false;

    // ---- a copy of the app

    public string $domain = '';

    public string $name = '';

    public string $cloneBranch = '';

    public string $env = 'staging';

    public bool $withDb = true;

    public function create(): void
    {
        abort_unless($this->can('previews.@create'), 403);

        $this->validate(['branch' => ['required', 'string', 'max:191'], 'db' => [Rule::in(['empty', 'copy', 'none'])]]);

        if ($this->start('previews.@create', __('Preview of :branch', ['branch' => $this->branch]), fn () => $this->app()->start(Feature::Previews, 'POST', '', array_filter([
            'branch' => trim($this->branch), 'db' => $this->db, 'keep' => $this->keep,
        ])), ['branch' => trim($this->branch), 'db' => $this->db])) {
            $this->reset('branch', 'db', 'keep');
            Flux::modal('cipi-preview')->close();
        }
    }

    /** Keep it when its branch is deleted, or let it go with it. */
    public function keepPreview(string $preview, bool $keep): void
    {
        $this->ours($preview);
        $this->change($keep ? 'previews.keep' : 'previews.let-go', fn () => $this->app()->keepPreview($preview, $keep), $keep ? __('Kept, even when its branch is deleted.') : __('It goes when its branch is deleted.'), ['preview' => $preview]);
    }

    public function deletePreview(string $preview): void
    {
        $this->ours($preview);
        $this->start('previews.delete', __('Delete the preview :name', ['name' => $preview]), fn () => $this->app()->deletePreview($preview), ['preview' => $preview]);
    }

    /** A preview is named by the browser: only one of this app's is ever touched. */
    private function ours(string $preview): void
    {
        abort_unless(in_array($preview, array_column((array) ($this->load(Feature::Previews)['data']['previews'] ?? []), 'name'), true), 404);
    }

    public function copyApp(): void
    {
        abort_unless($this->can('clone'), 403);

        $this->validate([
            'domain' => ['required', 'string', 'max:253', 'regex:/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i'],
            'name' => ['nullable', 'regex:/^[a-z][a-z0-9]{2,31}$/'],
            'cloneBranch' => ['nullable', 'string', 'max:64'],
            'env' => ['nullable', 'regex:/^[a-z0-9][a-z0-9_-]{0,31}$/i'],
        ], [], ['cloneBranch' => __('branch'), 'env' => __('environment')]);

        $clone = ['domain' => trim($this->domain), 'with_db' => $this->withDb, ...array_filter(['name' => $this->name, 'branch' => trim($this->cloneBranch), 'env' => $this->env])];

        if ($this->start('clone', __('Copy to :domain', ['domain' => $this->domain]), fn () => $this->app()->clone($clone), $clone)) {
            $this->reset('domain', 'name', 'cloneBranch', 'env', 'withDb');
            Flux::modal('cipi-clone')->close();
        }
    }

    public function render(): View
    {
        return view('livewire.projects.cipi.previews-card', ['read' => $this->load(Feature::Previews)]);
    }
}
