<?php

namespace App\Livewire\Admin;

use App\Audit\Audit;
use App\Inference\Inference;
use App\Inference\ModelCatalog;
use App\Server\ServerException;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Administration → Local inference: open models this server runs itself, so
 * that conversations can go on with no account anywhere. An administrator
 * installs the runtime (Ollama), picks the models that fit the server from a
 * list that says what each one needs, sets how much memory the service may
 * take, and lets people use it. The same models serve the code completion of
 * the editor.
 */
#[Layout('layouts::app')]
#[Title('Local inference · Administration')]
class LocalInference extends Component
{
    public ?string $error = null;

    /** People may run conversations on it; the switch on the page. */
    public bool $enabled = false;

    /** New conversations start on it, for everyone who has not chosen an agent themselves. */
    public bool $first = false;

    public int $context_length = 65536;

    public string $keep_alive = '30m';

    public int $parallel = 1;

    public bool $compact_cache = true;

    /** The model the editor completes code with: empty for none. */
    public string $completion_model = '';

    /** Any other tag of the Ollama library, typed by hand. */
    public string $custom_model = '';

    /** A model server elsewhere: its address and, when it asks for one, its token (never sent back to the page). */
    public string $remote_url = '';

    public string $remote_token = '';

    public function mount(Inference $inference): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $this->readSettings($inference);
    }

    private function readSettings(Inference $inference): void
    {
        $settings = $inference->settings();
        $this->enabled = $settings['enabled'];
        $this->first = $settings['first'];
        $this->context_length = $settings['context_length'];
        $this->keep_alive = $settings['keep_alive'];
        $this->parallel = $settings['parallel'];
        $this->compact_cache = $settings['compact_cache'];
        $this->completion_model = (string) $settings['completion_model'];
    }

    public function updatedEnabled(bool $on): void
    {
        $this->guard(function (Inference $inference) use ($on) {
            $inference->enable($on);
            Audit::action($on ? 'inference.enabled' : 'inference.disabled');
            Flux::toast(variant: 'success', text: $on
                ? __('People can run conversations on the local models: Local model, in Model & mode and in Settings → Accounts.')
                : __('Local inference is off for conversations. Those that ran on it stay, to read or to switch.'));
        });
    }

    public function updatedFirst(bool $on): void
    {
        $this->guard(function (Inference $inference) use ($on) {
            $inference->putFirst($on);
            Audit::action($on ? 'inference.first' : 'inference.not-first');
            Flux::toast(variant: 'success', text: $on
                ? __('New conversations start on the local model, for everyone who has not chosen another agent in Settings → Accounts.')
                : __('New conversations start on each person\'s own agent again; the local model stays one of the choices.'));
        });
    }

    /**
     * Use a model server elsewhere instead of this server's own runtime: a GPU machine in the
     * office, a rented one, anything that speaks Ollama's API or an OpenAI-compatible one.
     */
    public function connectRemote(): void
    {
        $this->guard(function (Inference $inference) {
            $found = $inference->connect($this->remote_url, $this->remote_token);
            // on from the start, as with an install: an administrator who connects it wants it used
            $inference->enable(true);
            $this->enabled = true;
            $this->remote_url = '';
            $this->remote_token = '';
            Audit::action('inference.remote-connected', null, ['url' => $inference->url(), 'token' => $inference->token() !== null, 'api' => $found['api']]);
            Flux::toast(variant: 'success', text: trans_choice(
                '{0} Connected to :url. It has no model yet: add one there.|{1} Connected to :url: one model there.|[2,*] Connected to :url: :count models there.',
                $found['models'], ['url' => $inference->url(), 'count' => $found['models']],
            ));
        });
    }

    public function disconnectRemote(): void
    {
        $this->guard(function (Inference $inference) {
            $url = $inference->url();
            $inference->disconnect();
            Audit::action('inference.remote-disconnected', null, ['url' => $url]);
            Flux::toast(variant: 'success', text: __('Disconnected from :url: its address and token are forgotten. Studio is back on this server\'s own runtime.', ['url' => $url]));
        });
    }

    /** Install the runtime, with the model that fits this server unless another is named. */
    public function install(?string $model = null): void
    {
        $this->guard(function (Inference $inference) use ($model) {
            $model ??= ModelCatalog::recommended($inference->hardware())['id'] ?? null;
            $completion = ModelCatalog::recommendedCompletion($inference->hardware())['id'] ?? null;
            $inference->install($model, $completion);
            $this->enabled = true;
            $this->completion_model = (string) $inference->settings()['completion_model'];
            Audit::action('inference.install-requested', null, ['model' => $model, 'completion' => $completion]);
            Flux::toast(variant: 'success', text: $model !== null
                ? __('Installing Ollama, then :model: this page follows it.', ['model' => $model])
                : __('Installing Ollama: this page follows it.'));
        });
    }

    /** Download a model of the catalogue, or the tag typed in the field. */
    public function download(?string $model = null): void
    {
        $custom = $model === null;
        $model ??= trim($this->custom_model);

        $this->guard(function (Inference $inference) use ($model, $custom) {
            $inference->pull($model);
            Audit::action('inference.model-requested', null, ['model' => $model]);

            if ($custom) {
                $this->custom_model = '';
            }

            Flux::toast(variant: 'success', text: __('Downloading :model: this page follows it.', ['model' => $model]));
        });
    }

    public function cancel(): void
    {
        $this->guard(function (Inference $inference) {
            $inference->cancel();
            Flux::toast(text: __('Stopped. What was downloaded stays: the next download goes on from there.'));
        });
    }

    public function remove(string $model): void
    {
        $this->guard(function (Inference $inference) use ($model) {
            $inference->remove($model);
            Audit::action('inference.model-removed', null, ['model' => $model]);
            $this->completion_model = (string) $inference->settings()['completion_model'];
            Flux::toast(text: __(':model removed from the server.', ['model' => $model]));
        });
    }

    /** The model conversations start on when they name none. */
    public function makeDefault(string $model): void
    {
        $this->guard(function (Inference $inference) use ($model) {
            $inference->setDefault($model);
            Flux::toast(variant: 'success', text: __(':model is the default for conversations on the local models.', ['model' => $model]));
        });
    }

    public function saveSettings(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $this->validate([
            'context_length' => ['required', Rule::in(array_keys((array) config('inference.context_lengths')))],
            'keep_alive' => ['required', Rule::in(array_map('strval', array_keys((array) config('inference.keep_alives'))))],
            'parallel' => ['required', 'integer', 'min:1', 'max:8'],
            'compact_cache' => ['boolean'],
        ]);

        $this->guard(function (Inference $inference) {
            $inference->configure([
                'context_length' => $this->context_length,
                'keep_alive' => $this->keep_alive,
                'parallel' => $this->parallel,
                'compact_cache' => $this->compact_cache,
            ]);
            Audit::action('inference.settings-changed', null, ['context_length' => $this->context_length, 'keep_alive' => $this->keep_alive, 'parallel' => $this->parallel]);
            Flux::toast(variant: 'success', text: __('Settings saved. The models load again with them at their next answer.'));
        });
    }

    /** Which model completes code in the editor of the Files tab: one of the installed ones, or none. */
    public function updatedCompletionModel(string $model): void
    {
        $this->guard(function (Inference $inference) use ($model) {
            $inference->setCompletionModel($model !== '' ? $model : null);
            Flux::toast(variant: 'success', text: $model !== ''
                ? __('The editor completes code with :model.', ['model' => $model])
                : __('Code completion in the editor is off.'));
        });
    }

    public function uninstall(bool $purge = false): void
    {
        $this->guard(function (Inference $inference) use ($purge) {
            $inference->uninstall($purge);
            $this->enabled = false;
            Audit::action('inference.uninstalled', null, ['purge' => $purge]);
            Flux::toast(text: $purge
                ? __('Ollama and its models are removed from the server.')
                : __('Ollama is removed from the server. Its models stay on disk, for the next install.'));
        });
    }

    private function guard(callable $action): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        try {
            $action(app(Inference::class));
            $this->error = null;
        } catch (ServerException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render(Inference $inference): View
    {
        $hardware = $inference->hardware();
        $installed = collect($inference->models())->keyBy('name');
        $task = $inference->task();
        $recommended = ModelCatalog::recommended($hardware);

        $catalog = array_map(fn (array $model) => [
            ...$model,
            'fit' => ModelCatalog::fit($model, $hardware),
            'installed' => $installed->has($model['id']),
            'recommended' => $recommended !== null && $recommended['id'] === $model['id'],
            // the download needs its room, and some to spare
            'no_room' => $hardware->diskFreeMb !== null && ! $installed->has($model['id']) && $hardware->diskFreeMb < ($model['download_gb'] + 2) * 1024,
        ], ModelCatalog::all());

        return view('livewire.admin.local-inference', [
            'managed' => $inference->managed(),
            'installed' => $inference->installed(),
            'version' => $inference->version(),
            'reachable' => $inference->reachable(),
            'url' => $inference->url(),
            // a model server elsewhere: where, whether a token goes with the requests, and what it speaks
            'remote' => $inference->remote() !== null ? ['url' => $inference->url(), 'token' => $inference->token() !== null] : null,
            'api' => $inference->api(),
            'server' => config('studio.driver') === 'native',
            'hardware' => $hardware,
            'task' => $task,
            'running' => ($task['status'] ?? null) === 'running',
            'models' => $installed->values()->all(),
            'default' => $inference->defaultModel(),
            'ready' => $inference->ready(),
            'tiers' => (array) config('inference.tiers'),
            'catalog' => collect($catalog)->groupBy('tier'),
            'recommended' => $recommended,
            'recommendedCompletion' => ModelCatalog::recommendedCompletion($hardware),
            'completions' => array_map(fn (array $model) => [...$model, 'installed' => $installed->has($model['id'])], ModelCatalog::completions()),
            'completionModels' => $inference->completionModels(),
            'contextLengths' => (array) config('inference.context_lengths'),
            'keepAlives' => (array) config('inference.keep_alives'),
        ]);
    }
}
