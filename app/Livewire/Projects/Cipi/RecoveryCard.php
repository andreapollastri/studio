<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;

/** A database of the app as it was at a moment: into a new one beside it, never over the one in use. */
#[Lazy]
class RecoveryCard extends Card
{
    public string $database = '';

    public string $ago = '';

    public string $moment = '';

    protected function allowed(): bool
    {
        return $this->can('recover');
    }

    /** @return list<array<string, mixed>> the app's databases the server can bring back: the other apps' stay out of this page */
    private function databases(): array
    {
        $app = $this->item()->resource_id;

        return array_values(array_filter(
            (array) ($this->load(Feature::Recovery)['data']['databases'] ?? []),
            fn ($database) => is_array($database) && isset($database['name']) && (($database['app'] ?? null) === $app || $database['name'] === $app),
        ));
    }

    public function recover(): void
    {
        abort_unless($this->can('recover'), 403);

        $names = array_column($this->databases(), 'name');
        $this->database = $this->database !== '' ? $this->database : (string) ($names[0] ?? '');

        abort_unless(in_array($this->database, $names, true), 404);

        $this->validate([
            'ago' => ['nullable', 'regex:/^\d{1,5}[mhd]$/', 'required_without:moment'],
            'moment' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s', 'required_without:ago'],
        ], ['ago.required_without' => __('Say how long ago, or the moment.'), 'moment.required_without' => '', 'ago.regex' => __('Write it as 30m, 2h or 1d.')]);

        // the server reads the moment on its own clock, as the page says beside the field
        $when = $this->ago !== '' ? ['ago' => $this->ago] : ['to' => str_replace('T', ' ', $this->moment)];

        if ($this->start('recover', __(':database as it was', ['database' => $this->database]), fn () => $this->app()->recoverDatabase($this->database, $when), ['database' => $this->database, ...$when])) {
            $this->reset('ago', 'moment');
        }
    }

    public function render(): View
    {
        return view('livewire.projects.cipi.recovery-card', ['read' => $this->load(Feature::Recovery), 'databases' => $this->databases()]);
    }
}
