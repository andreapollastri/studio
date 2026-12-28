<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;

/** A certificate of the customer's own, in place of Let's Encrypt's. Its private key only passes through. */
#[Lazy]
class CertificateCard extends Card
{
    public string $certificate = '';

    public string $privateKey = '';

    public string $chain = '';

    public bool $editing = false;

    protected function allowed(): bool
    {
        return $this->can('certificate');
    }

    public function install(): void
    {
        abort_unless($this->can('certificate'), 403);

        $this->validate([
            'certificate' => ['required', 'string', 'max:65536', 'regex:/-----BEGIN CERTIFICATE-----/'],
            'privateKey' => ['required', 'string', 'max:16384', 'regex:/-----BEGIN [A-Z ]*PRIVATE KEY-----/'],
            'chain' => ['nullable', 'string', 'max:65536'],
        ], [], ['privateKey' => __('private key')]);

        $answer = $this->change('certificate', fn () => $this->app()->change(Feature::Certificate, 'PUT', '', array_filter([
            'certificate' => $this->certificate, 'private_key' => $this->privateKey, 'chain' => trim($this->chain),
        ])), '', [], 'certificate');

        // kept neither here nor in the page, whatever the server answered
        $this->reset('privateKey');

        if ($answer !== null) {
            $this->reset('certificate', 'chain', 'editing');
            Flux::toast(variant: 'success', duration: 10000, text: implode(' ', [__('The app answers with your certificate.'), ...array_filter((array) data_get($answer, 'notes', []), 'is_string')]));
        }
    }

    public function remove(): void
    {
        $this->change('certificate', fn () => $this->app()->change(Feature::Certificate, 'DELETE'), __('Your certificate is gone: Let\'s Encrypt\'s is back.'), ['removed' => true]);
    }

    public function render(): View
    {
        return view('livewire.projects.cipi.certificate-card', ['read' => $this->load(Feature::Certificate)]);
    }
}
