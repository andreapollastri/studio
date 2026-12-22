<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use App\Infrastructure\ConnectorException;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;

/** How the server reaches the repository and the repository the server: the deploy key and the webhook. */
#[Lazy]
class RepositoryCard extends Card
{
    /** The webhook's secret goes to the page only once somebody asks to see it. */
    public bool $secret = false;

    /** The Git provider refused the server's token: the new key is then added to the repository by hand. */
    public bool $manual = false;

    protected function allowed(): bool
    {
        return $this->can('git');
    }

    public function showSecret(): void
    {
        abort_unless($this->can('git'), 403);

        $this->secret = ! $this->secret;
    }

    public function newKey(bool $manual = false): void
    {
        $answer = $this->change('git', function () use ($manual) {
            try {
                return $this->app()->change(Feature::DeployKey, 'POST', '/regenerate', array_filter(['manual' => $manual]));
            } catch (ConnectorException $e) {
                $this->manual = ! $manual && $e->getCode() === 422;

                throw $e;
            }
        }, '', ['change' => 'deploy-key']);

        if ($answer !== null) {
            $this->manual = false;
            Flux::toast(variant: 'success', duration: 10000, text: (string) (data_get($answer, 'message') ?: __('New deploy key in place.')));
        }
    }

    /** A push deploys by itself, or waits for somebody to deploy. */
    public function auto(bool $on): void
    {
        $this->change('git', fn () => $this->app()->change(Feature::Webhook, 'PUT', '/auto', ['auto' => $on]), $on ? __('A push to the branch deploys by itself.') : __('A push no longer deploys: deploy by hand.'), ['change' => 'webhook-auto', 'auto' => $on]);
    }

    public function newSecret(): void
    {
        $answer = $this->change('git', fn () => $this->app()->change(Feature::Webhook, 'POST', '/rotate'), '', ['change' => 'webhook-secret']);

        if ($answer !== null) {
            Flux::toast(variant: 'success', duration: 10000, text: (string) (data_get($answer, 'message') ?: __('New secret in place.')));
        }
    }

    public function registerAgain(): void
    {
        $this->start('git', __('Webhook on the Git provider'), fn () => $this->app()->start(Feature::Webhook, 'POST', '/recreate'), ['change' => 'webhook']);
    }

    public function render(): View
    {
        return view('livewire.projects.cipi.repository-card', [
            'key' => $this->load(Feature::DeployKey),
            'webhook' => $this->load(Feature::Webhook, seconds: 0),
        ]);
    }
}
