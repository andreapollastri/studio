<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;

/** What a deploy of the app does on the server, step by step, and how long it may take. */
#[Lazy]
class DeployConfigCard extends Card
{
    /** @var array<string, bool> */
    public array $steps = [];

    public ?int $keep_releases = null;

    public ?int $build_timeout = null;

    public ?int $step_timeout = null;

    public string $node_build = '';

    public string $extra_artisan = '';

    public bool $editing = false;

    protected function allowed(): bool
    {
        return $this->can('deploy-config');
    }

    /** @return array<string, string> the steps that are on or off, in the order a deploy runs them */
    public static function steps(): array
    {
        return [
            'predeploy_snapshot' => __('Snapshot of the database before'),
            'migrate' => __('Migrations'),
            'storage_link' => __('Storage link'),
            'optimize' => __('Config, routes and views cached'),
            'queue_restart' => __('Queue workers restarted'),
            'horizon_terminate' => __('Horizon restarted'),
        ];
    }

    public function edit(): void
    {
        $config = $this->load(Feature::DeployConfig)['data'] ?? [];

        // a Node app has no artisan steps: only what the server names can be changed
        $this->steps = array_map(fn ($on) => (bool) $on, array_intersect_key($config, self::steps()));
        $this->keep_releases = is_numeric($config['keep_releases'] ?? null) ? (int) $config['keep_releases'] : null;
        $this->build_timeout = is_numeric($config['build_timeout'] ?? null) ? (int) $config['build_timeout'] : null;
        $this->step_timeout = is_numeric($config['step_timeout'] ?? null) ? (int) $config['step_timeout'] : null;
        $this->node_build = (string) ($config['node_build'] ?? '');
        $this->extra_artisan = implode("\n", array_filter((array) ($config['extra_artisan'] ?? []), 'is_string'));
        $this->editing = true;
    }

    public function save(): void
    {
        abort_unless($this->can('deploy-config'), 403);

        $this->validate([
            'keep_releases' => ['nullable', 'integer', 'min:1', 'max:20'],
            'build_timeout' => ['nullable', 'integer', 'min:60', 'max:3600'],
            'step_timeout' => ['nullable', 'integer', 'min:60', 'max:1800'],
            'node_build' => ['nullable', 'string', 'max:500'],
            'extra_artisan' => ['nullable', 'string', 'max:5000'],
        ]);

        $before = $this->load(Feature::DeployConfig, seconds: 0)['data'] ?? [];
        $after = array_filter([
            ...array_map(fn ($on) => (bool) $on, array_intersect_key($this->steps, self::steps())),
            'keep_releases' => $this->keep_releases,
            'build_timeout' => $this->build_timeout,
            'step_timeout' => $this->step_timeout,
            'node_build' => trim($this->node_build),
            'extra_artisan' => array_values(array_filter(array_map('trim', preg_split('/\R/', $this->extra_artisan) ?: []))),
        ], fn ($value) => $value !== null);

        // only what the server knows and what is different: a Node app refuses the rest
        $changed = array_filter($after, fn ($value, $key) => array_key_exists($key, $before) && ($before[$key] ?? (is_array($value) ? [] : '')) !== $value, ARRAY_FILTER_USE_BOTH);

        if ($changed === []) {
            $this->editing = false;

            return;
        }

        $saved = $this->change('deploy-config', fn () => $this->app()->change(Feature::DeployConfig, 'PUT', '', $changed), __('Saved: the next deploy runs it.'), ['changed' => array_keys($changed)]);
        $this->editing = $saved === null;
    }

    public function render(): View
    {
        return view('livewire.projects.cipi.deploy-config-card', ['read' => $this->load(Feature::DeployConfig)]);
    }
}
