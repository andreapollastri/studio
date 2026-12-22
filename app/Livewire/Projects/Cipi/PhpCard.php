<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Lazy;

/** The php.ini of the app alone, its JIT and, for an Octane app, the PHP that answers the requests. */
#[Lazy]
class PhpCard extends Card
{
    public string $setting = '';

    public string $value = '';

    public string $jitMode = 'tracing';

    public string $jitBuffer = '128M';

    protected function allowed(): bool
    {
        return $this->can('php-settings') || $this->can('octane-restart');
    }

    public function pick(string $setting): void
    {
        $row = collect($this->settings())->firstWhere('key', $setting);

        $this->setting = $row === null ? '' : $setting;
        $this->value = (string) ($row['value'] ?? '');
        $this->resetValidation();
    }

    /** @return list<array<string, mixed>> */
    private function settings(): array
    {
        return array_values(array_filter((array) ($this->load(Feature::PhpSettings)['data']['settings'] ?? []), 'is_array'));
    }

    public function save(): void
    {
        abort_unless($this->can('php-settings'), 403);

        $this->validate([
            'setting' => ['required', Rule::in(array_column($this->settings(), 'key'))],
            'value' => ['required', 'string', 'max:64', 'regex:/^[\w.+\/ -]+$/'],
        ], ['setting.*' => __('Pick a setting first.')]);

        if ($this->start('php-settings', $this->setting.' = '.$this->value, fn () => $this->app()->start(Feature::PhpSettings, 'PUT', '', ['settings' => [$this->setting => trim($this->value)]]), ['setting' => $this->setting, 'value' => trim($this->value)])) {
            $this->reset('setting', 'value');
        }
    }

    /** Back to the value of the server. */
    public function follow(string $setting): void
    {
        abort_unless(in_array($setting, array_column($this->settings(), 'key'), true), 404);

        $this->start('php-settings', __(':setting as on the server', ['setting' => $setting]), fn () => $this->app()->start(Feature::PhpSettings, 'DELETE', '', ['keys' => [$setting]]), ['setting' => $setting, 'value' => null]);
    }

    public function jit(bool $on): void
    {
        abort_unless($this->can('php-settings'), 403);

        $this->validate(['jitMode' => [Rule::in(['tracing', 'function'])], 'jitBuffer' => ['required', 'regex:/^\d+[MG]$/']]);

        $this->start('php-settings', $on ? __('JIT on') : __('JIT off'), fn () => $this->app()->start(Feature::Jit, 'PUT', '', $on ? ['enabled' => true, 'mode' => $this->jitMode, 'buffer' => $this->jitBuffer] : ['enabled' => false]), ['jit' => $on]);
    }

    public function restartOctane(): void
    {
        $this->start('octane-restart', __('Restart Octane'), fn () => $this->app()->start(Feature::Octane, 'POST', '/restart'));
    }

    public function render(): View
    {
        $settings = $this->can('php-settings');

        return view('livewire.projects.cipi.php-card', [
            'ini' => $settings ? $this->load(Feature::PhpSettings) : [],
            'jit' => $settings ? $this->load(Feature::Jit) : [],
            'octane' => $this->load(Feature::Octane),
        ]);
    }
}
