<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;

/** The security scans of the app: its last grade, the issues still open and what was said of each. */
#[Lazy]
class ScannerCard extends Card
{
    public string $status = '';

    protected function allowed(): bool
    {
        return $this->can('scanner');
    }

    public function scan(string $profile): void
    {
        abort_unless(in_array($profile, ['quick', 'standard', 'deep'], true), 422);

        $this->start('scanner', __('Security scan'), fn () => $this->app()->start(Feature::Scanner, 'POST', '/scan', ['profile' => $profile]), ['profile' => $profile]);
    }

    public function mark(string $code, string $status): void
    {
        abort_unless(in_array($status, ['ack', 'fixed', 'false-positive', 'reopen'], true) && preg_match('/^[A-Za-z0-9._-]{1,64}$/', $code) === 1, 422);

        $this->change('scanner', fn () => $this->app()->change(Feature::ScannerIssues, 'PUT', '/'.rawurlencode($code), ['status' => $status]), __('Marked.'), ['issue' => $code, 'status' => $status]);
    }

    public function render(): View
    {
        $read = $this->load(Feature::Scanner);
        $status = in_array($this->status, ['fixed', 'false_positive', 'all'], true) ? $this->status : null;

        return view('livewire.projects.cipi.scanner-card', [
            'read' => $read,
            'issues' => isset($read['data']) ? $this->load(Feature::ScannerIssues, array_filter(['status' => $status])) : [],
        ]);
    }
}
