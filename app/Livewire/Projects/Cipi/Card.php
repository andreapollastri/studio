<?php

namespace App\Livewire\Projects\Cipi;

use App\Audit\Audit;
use App\Infrastructure\Cipi\CipiApp;
use App\Infrastructure\Cipi\Feature;
use App\Infrastructure\ConnectorException;
use App\Livewire\Projects\CipiAppHub;
use App\Models\ProjectResource;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

/**
 * One feature of a Cipi app on its page (CipiAppHub): read when it comes into view, each on its
 * own, so a slow command on the server never holds up the others. A server too old for it says
 * which Cipi it needs, in place of the figures.
 *
 * A change the server answers at once ends here; one that runs as a job goes to the page, which
 * follows every job in one place and tells the cards when it has ended.
 */
abstract class Card extends Component
{
    #[Locked]
    public string $resource = '';

    public function mount(string $resource): void
    {
        $this->resource = $resource;

        abort_unless($this->item()->isVisibleTo(auth()->user()) && $this->item()->isCipiApp(), 403);
        abort_unless($this->allowed(), 403);
    }

    /** Whether this person sees the card at all; the ones that only read are for whoever sees the app. */
    protected function allowed(): bool
    {
        return true;
    }

    protected function item(): ProjectResource
    {
        return once(fn () => ProjectResource::query()->with(['account', 'project'])->where('uuid', $this->resource)->firstOrFail());
    }

    protected function app(): CipiApp
    {
        return once(fn () => CipiApp::fromResource($this->item()));
    }

    /** May this person run that action of the resource? */
    public function can(string $action): bool
    {
        return $this->item()->allows(auth()->user(), $action);
    }

    /**
     * What the server says of a feature, kept a little while: `data`, or a `note` when it has
     * nothing to show for this app or this Cipi, or the `error`.
     *
     * @param  array<string, mixed>  $query
     * @param  int  $seconds  0 for what holds a secret: it is never kept
     * @return array{data?: array<string, mixed>, note?: string, error?: string}
     */
    protected function load(Feature $feature, array $query = [], string $under = '', int $seconds = 30): array
    {
        $read = fn (): array => ['data' => $this->app()->feature($feature, $query, $under)];

        try {
            $answer = $seconds > 0
                ? Cache::remember($this->item()->account->cacheKey('cipi-feature', $this->item()->resource_id, $feature->value.$under, (string) json_encode($query)), $seconds, $read)
                : $read();
        } catch (ConnectorException $e) {
            // 409 and 422: this app has none of it (a custom app, no live release…), and the server says why
            return in_array($e->getCode(), [409, 422], true) ? ['note' => $e->getMessage()] : ['error' => $e->getMessage()];
        } catch (Throwable $e) {
            report($e);

            return ['error' => __('Studio could not make sense of the answer: :reason', ['reason' => $e->getMessage()])];
        }

        return $answer['data'] === null ? ['note' => $feature->missing()] : ['data' => $answer['data']];
    }

    /**
     * A change the server makes at once: its answer, or null when it refused, already said.
     *
     * @param  callable(): mixed  $change
     * @param  array<string, mixed>  $log  what the audit keeps of it; never a secret
     * @param  string|null  $field  where a refusal is written when it is about a text: a toast would go away
     */
    protected function change(string $action, callable $change, string $done, array $log = [], ?string $field = null): mixed
    {
        abort_unless($this->can($action), 403);

        try {
            $answer = $change() ?? true;
        } catch (Throwable $e) {
            $this->refused($e, $field);

            return null;
        }

        $this->record($action, $log);
        $this->item()->account->forget();

        if ($done !== '') {
            Flux::toast(variant: 'success', text: $done);
        }

        return $answer;
    }

    /**
     * A change that runs as a job: the page follows it. The ticket is encrypted, as the browser
     * carries it: nobody follows the job of another app by its id.
     *
     * @param  callable(): string  $start
     * @param  array<string, mixed>  $log
     */
    protected function start(string $action, string $label, callable $start, array $log = []): bool
    {
        abort_unless($this->can($action), 403);

        try {
            $id = $start();
        } catch (Throwable $e) {
            $this->refused($e);

            return false;
        }

        $this->record($action, $log);
        $this->dispatch('cipi-job', ticket: encrypt(['resource' => $this->resource, 'id' => $id, 'label' => $label]))->to(CipiAppHub::class);

        return true;
    }

    private function refused(Throwable $e, ?string $field = null): void
    {
        if (! $e instanceof ConnectorException) {
            report($e);
        }

        $reason = $e instanceof ConnectorException ? $e->getMessage() : __('Studio could not make sense of the answer: :reason', ['reason' => $e->getMessage()]);

        if ($field !== null) {
            $this->addError($field, $reason);

            return;
        }

        Flux::toast(variant: 'danger', duration: 10000, text: $reason);
    }

    /** @param  array<string, mixed>  $log */
    private function record(string $action, array $log): void
    {
        $item = $this->item();
        $context = ['connector' => 'cipi', 'account' => $item->account->uuid, 'section' => 'apps', 'row' => $item->resource_id, ...$log, 'project_resource' => $item->uuid];

        Log::info('infrastructure', ['user' => auth()->id(), 'action' => $action, ...$context]);
        Audit::action('infrastructure.'.$action, null, $context);
    }

    public function refresh(): void
    {
        $this->item()->account->forget();
    }

    /** A job of the server ended: what the card shows may have changed. */
    #[On('cipi-changed')]
    public function changed(): void
    {
        // the page has forgotten what it had read already: rendering again is all there is to do
    }

    public function placeholder(): View
    {
        return view('livewire.projects.resource-card-placeholder');
    }
}
