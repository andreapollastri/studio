<?php

namespace App\Inference;

use App\Models\Setting;
use App\Server\ServerException;
use App\Server\StudioAdmin;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The installation's own inference: Ollama on this server (or wherever
 * STUDIO_INFERENCE_URL points), which the "local" agent runs on. Installing
 * it, changing its settings and downloading a model need root, so they go
 * through the helper (studio-admin inference-*), the long ones as a unit of
 * their own that writes a state file Studio reads. What is installed and what
 * a model can do is asked of the runtime's own API, which needs no key on the
 * loopback.
 *
 * Whether people may use it is the administrators' switch; it is ready once
 * a model that can use tools is there.
 */
final class Inference
{
    private const SETTINGS = 'inference';

    /** A tag of the Ollama library, or of a person's namespace there: name[:tag], nothing a shell could read otherwise. */
    public const MODEL = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,60}(\/[A-Za-z0-9][A-Za-z0-9._-]{0,80})?(:[A-Za-z0-9][A-Za-z0-9._-]{0,80})?$/';

    /** @var array{enabled: bool, first: bool, model: string|null, completion_model: string|null, context_length: int, keep_alive: string, parallel: int, compact_cache: bool}|null */
    private ?array $settings = null;

    /** The setting that holds the model server elsewhere: its address, and its token encrypted. */
    private const REMOTE = 'inference.remote';

    /** @var array{url: string, token: string|null}|false|null false: not read yet */
    private array|false|null $remote = false;

    public function __construct(private readonly StudioAdmin $admin) {}

    /**
     * A server installation can install the runtime itself; a local one only uses what answers
     * at the address, and so does one the administrators pointed at a model server elsewhere.
     */
    public function managed(): bool
    {
        return config('studio.driver') === 'native' && $this->remote() === null;
    }

    public function url(): string
    {
        return $this->remote()['url'] ?? (string) config('inference.url');
    }

    /** The token the model server asks for: the remote's own, or STUDIO_INFERENCE_TOKEN next to STUDIO_INFERENCE_URL. */
    public function token(): ?string
    {
        if (($remote = $this->remote()) !== null) {
            return $remote['token'];
        }

        $token = config('inference.token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    // ------------------------------------------------- a model server elsewhere --

    /**
     * The model server elsewhere the administrators connected (Administration → Local
     * inference): a GPU machine in the office, a rented one, any server that speaks Ollama's
     * API or an OpenAI-compatible one. Null while Studio runs on this server's own runtime.
     *
     * @return array{url: string, token: string|null}|null
     */
    public function remote(): ?array
    {
        if ($this->remote !== false) {
            return $this->remote;
        }

        $kept = Setting::get(self::REMOTE);

        if (! is_array($kept) || ! is_string($kept['url'] ?? null) || $kept['url'] === '') {
            return $this->remote = null;
        }

        $token = null;

        if (is_string($kept['token'] ?? null) && $kept['token'] !== '') {
            try {
                $token = Crypt::decryptString($kept['token']);
            } catch (Throwable) {
                // encrypted with another APP_KEY: the server will refuse the request, and the page says to connect again
                $token = null;
            }
        }

        return $this->remote = ['url' => $kept['url'], 'token' => $token];
    }

    /**
     * Point Studio at a model server elsewhere. It is asked before anything is kept: an
     * address that does not answer, or a token it refuses, changes nothing. The token is
     * kept encrypted.
     *
     * @return array{api: string, models: int}
     */
    public function connect(string $address, ?string $token = null): array
    {
        $url = self::address($address);
        $token = $token !== null && trim($token) !== '' ? trim($token) : null;

        if ($token !== null && (strlen($token) > 4096 || ! preg_match('/^[\x21-\x7e]+$/', $token))) {
            throw new ServerException(__('A token is one line of letters, digits and symbols, with no spaces.'));
        }

        $found = $this->probe($url, $token);

        Setting::put(self::REMOTE, ['url' => $url, 'token' => $token !== null ? Crypt::encryptString($token) : null]);
        $this->remote = false;
        $this->forget();

        return $found;
    }

    /** Back to this server's own runtime (or to none): the address and the token are forgotten. */
    public function disconnect(): void
    {
        Setting::query()->where('key', self::REMOTE)->delete();
        $this->remote = false;
        $this->forget();
    }

    /**
     * An address as an administrator types or pastes it: "10.0.0.5:11434" gets http://, a
     * trailing /v1 or /api goes (Studio adds the path of each request itself).
     */
    public static function address(string $typed): string
    {
        $typed = trim($typed);

        if ($typed !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*://#i', $typed)) {
            $typed = 'http://'.$typed;
        }

        $parts = parse_url($typed);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? (string) ($parts['host'] ?? '') : '';

        if (! is_array($parts) || ! in_array($scheme, ['http', 'https'], true) || $host === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ! (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false)) {
            throw new ServerException(__('That is not an address Studio can reach. Write it as https://host:port, or as an IP address with its port.'));
        }

        $path = (string) preg_replace('#/(v1|api)$#', '', rtrim((string) ($parts['path'] ?? ''), '/'));

        return $scheme.'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '').$path;
    }

    /**
     * Ask a model server what it is: Ollama's API, or an OpenAI-compatible one.
     *
     * @return array{api: string, models: int}
     */
    private function probe(string $url, ?string $token): array
    {
        $refused = fn (int $status): bool => in_array($status, [401, 403], true);

        try {
            $tags = $this->client($url, $token)->get('/api/tags');

            if (! $refused($tags->status())) {
                if ($tags->successful() && is_array($tags->json('models'))) {
                    return ['api' => 'ollama', 'models' => count($tags->json('models'))];
                }

                $models = $this->client($url, $token)->get('/v1/models');

                if ($models->successful() && is_array($models->json('data'))) {
                    return ['api' => 'openai', 'models' => count($models->json('data'))];
                }

                if (! $refused($models->status())) {
                    throw new ServerException(__(':url answers, but not as a model server: Studio asks for Ollama\'s API (/api/tags) or an OpenAI-compatible one (/v1/models).', ['url' => $url]));
                }
            }
        } catch (ServerException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ServerException(__('Nothing answered at :url (:error). Check the address, the port and that this server can reach it.', ['url' => $url, 'error' => $e->getMessage()]), previous: $e);
        }

        throw new ServerException($token === null
            ? __(':url asks for a token: write the one it expects.', ['url' => $url])
            : __(':url refused the token.', ['url' => $url]));
    }

    /** What the model server speaks: Ollama's own API (everything works), an OpenAI-compatible one (conversations), or nothing that answers. */
    public function api(): ?string
    {
        if ($this->version() !== null) {
            return 'ollama';
        }

        return $this->models() !== [] ? 'openai' : null;
    }

    public function reachable(): bool
    {
        return $this->api() !== null;
    }

    /**
     * @return array{enabled: bool, first: bool, model: string|null, completion_model: string|null, context_length: int, keep_alive: string, parallel: int, compact_cache: bool}
     */
    public function settings(): array
    {
        if ($this->settings !== null) {
            return $this->settings;
        }

        $kept = (array) Setting::get(self::SETTINGS, []);
        $defaults = (array) config('inference.defaults');
        $lengths = array_keys((array) config('inference.context_lengths'));
        $keeps = array_map('strval', array_keys((array) config('inference.keep_alives')));
        $context = (int) ($kept['context_length'] ?? $defaults['context_length']);
        $keep = (string) ($kept['keep_alive'] ?? $defaults['keep_alive']);

        return $this->settings = [
            'enabled' => (bool) ($kept['enabled'] ?? false),
            'first' => (bool) ($kept['first'] ?? false),
            'model' => is_string($kept['model'] ?? null) && $kept['model'] !== '' ? $kept['model'] : null,
            'completion_model' => is_string($kept['completion_model'] ?? null) && $kept['completion_model'] !== '' ? $kept['completion_model'] : null,
            'context_length' => in_array($context, $lengths, true) ? $context : (int) $defaults['context_length'],
            'keep_alive' => in_array($keep, $keeps, true) ? $keep : (string) $defaults['keep_alive'],
            'parallel' => max(1, min(8, (int) ($kept['parallel'] ?? $defaults['parallel']))),
            'compact_cache' => (bool) ($kept['compact_cache'] ?? $defaults['compact_cache']),
        ];
    }

    /** @param  array<string, mixed>  $values */
    private function keep(array $values): void
    {
        Setting::put(self::SETTINGS, [...$this->settings(), ...$values]);
        $this->settings = null;
    }

    /** The administrators let people run conversations on it. */
    public function enabled(): bool
    {
        return $this->settings()['enabled'];
    }

    /**
     * The installation works on its own model first: new conversations start there for
     * everyone who has not chosen an agent themselves (a person's own choice still wins,
     * and a provider stays one click away).
     */
    public function first(): bool
    {
        return $this->enabled() && $this->settings()['first'];
    }

    public function putFirst(bool $on): void
    {
        $this->keep(['first' => $on]);
    }

    /** Switched on, answering, and with a model an agent can work with. */
    public function ready(): bool
    {
        return $this->enabled() && $this->chatModels() !== [];
    }

    // ------------------------------------------------------------- the runtime --

    /**
     * What the helper knows of the service: installed, version, active, the settings it runs
     * with, the hardware. Empty on a local installation, or when the helper does not answer.
     *
     * @return array<string, mixed>
     */
    public function server(): array
    {
        if (! $this->managed()) {
            return [];
        }

        return Cache::remember('inference:server', 20, function () {
            try {
                return $this->admin->run('inference-status');
            } catch (Throwable $e) {
                report($e);

                return [];
            }
        });
    }

    public function installed(): bool
    {
        return $this->managed() ? (bool) ($this->server()['installed'] ?? false) : $this->reachable();
    }

    public function hardware(): Hardware
    {
        return Hardware::from(is_array($this->server()['hardware'] ?? null) ? $this->server()['hardware'] : null);
    }

    /** The runtime's version as its API says it: null when nothing answers at the address. */
    public function version(): ?string
    {
        return Cache::remember('inference:version', 20, function () {
            try {
                $version = $this->http()->get('/api/version')->json('version');

                return is_string($version) && $version !== '' ? $version : null;
            } catch (Throwable) {
                return null;
            }
        });
    }

    /**
     * The models on the server, by name: their size, what they are, whether they can use
     * tools (an agent needs that) and the context they were built for.
     *
     * @return list<array{name: string, size: int, parameters: string|null, quantization: string|null, tools: bool, insert: bool, context: int|null}>
     */
    public function models(): array
    {
        return Cache::remember('inference:models', 45, function () {
            try {
                $listed = $this->http()->get('/api/tags')->throw()->json('models');
            } catch (Throwable) {
                // this server's own runtime is Ollama; a server elsewhere may be an OpenAI-compatible one
                return $this->managed() ? [] : $this->compatibleModels();
            }

            $models = [];

            foreach (is_array($listed) ? $listed : [] as $row) {
                $name = is_array($row) ? (string) ($row['name'] ?? $row['model'] ?? '') : '';

                if ($name === '' || ! preg_match(self::MODEL, $name)) {
                    continue;
                }

                $shown = $this->show($name);
                $models[] = [
                    'name' => $name,
                    'size' => (int) ($row['size'] ?? 0),
                    'parameters' => is_string($row['details']['parameter_size'] ?? null) ? $row['details']['parameter_size'] : null,
                    'quantization' => is_string($row['details']['quantization_level'] ?? null) ? $row['details']['quantization_level'] : null,
                    // a runtime too old to say what a model can do: trust the catalogue, which lists only models that can
                    'tools' => $shown['capabilities'] === null ? ModelCatalog::find($name) !== null : in_array('tools', $shown['capabilities'], true),
                    // fill-in-the-middle, which the editor's completion is made of
                    'insert' => $shown['capabilities'] === null ? ModelCatalog::completion($name) !== null : in_array('insert', $shown['capabilities'], true),
                    'context' => $shown['context'],
                ];
            }

            usort($models, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

            return $models;
        });
    }

    /**
     * The models of an OpenAI-compatible server, which says their names and nothing else: each
     * is taken as able to use tools (a conversation finds out), none as able to complete code
     * in the editor (that is asked of Ollama's API).
     *
     * @return list<array{name: string, size: int, parameters: string|null, quantization: string|null, tools: bool, insert: bool, context: int|null}>
     */
    private function compatibleModels(): array
    {
        try {
            $listed = $this->http()->get('/v1/models')->throw()->json('data');
        } catch (Throwable) {
            return [];
        }

        $models = [];

        foreach (is_array($listed) ? $listed : [] as $row) {
            $name = is_array($row) && is_string($row['id'] ?? null) ? $row['id'] : '';

            if ($name !== '' && preg_match(self::MODEL, $name)) {
                $models[] = ['name' => $name, 'size' => 0, 'parameters' => null, 'quantization' => null, 'tools' => true, 'insert' => false, 'context' => null];
            }
        }

        usort($models, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        return $models;
    }

    /**
     * @return array{capabilities: list<string>|null, context: int|null}
     */
    private function show(string $model): array
    {
        try {
            $data = $this->http()->post('/api/show', ['model' => $model])->throw()->json();
        } catch (Throwable) {
            return ['capabilities' => null, 'context' => null];
        }

        $context = null;

        foreach ((array) ($data['model_info'] ?? []) as $key => $value) {
            if (str_ends_with((string) $key, '.context_length') && is_numeric($value)) {
                $context = (int) $value;
            }
        }

        return [
            'capabilities' => is_array($data['capabilities'] ?? null) ? array_values(array_filter($data['capabilities'], 'is_string')) : null,
            'context' => $context,
        ];
    }

    /**
     * The models a conversation can run on: installed, able to use tools, and large enough to
     * be an agent. The small ones the editor completes code with say they can use tools and
     * cannot drive an agent: they write the call of a tool as text, and that text is all the
     * conversation gets.
     *
     * @return list<array{name: string, size: int, parameters: string|null, quantization: string|null, tools: bool, insert: bool, context: int|null}>
     */
    public function chatModels(): array
    {
        return array_values(array_filter($this->models(), fn (array $model) => $model['tools'] && ! self::editorOnly($model)));
    }

    /**
     * A model for the editor's completion and nothing else: one the catalogue lists for it, or
     * any under three billion parameters ("1.5B", "494M").
     *
     * @param  array{name: string, parameters: string|null}  $model
     */
    public static function editorOnly(array $model): bool
    {
        if (ModelCatalog::completion($model['name']) !== null) {
            return true;
        }

        if (is_string($model['parameters']) && preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*([MB])$/i', trim($model['parameters']), $m)) {
            return (float) $m[1] * (strtoupper($m[2]) === 'M' ? 0.001 : 1.0) < 3.0;
        }

        return false;
    }

    /**
     * The model a conversation gets when it names none: the administrators' choice while it
     * is installed, else the largest there is (a small one next to it is there for the editor).
     */
    public function defaultModel(): ?string
    {
        $models = $this->chatModels();
        $chosen = $this->settings()['model'];

        if ($chosen !== null && in_array($chosen, array_column($models, 'name'), true)) {
            return $chosen;
        }

        usort($models, fn (array $a, array $b) => $b['size'] <=> $a['size']);

        return $models[0]['name'] ?? null;
    }

    // --------------------------------------------------------- code completion --

    /**
     * The models that can fill in the middle of a file: what the editor completes with.
     *
     * @return list<string>
     */
    public function completionModels(): array
    {
        return array_column(array_filter($this->models(), fn (array $model) => $model['insert']), 'name');
    }

    /** The model the editor completes code with: the administrators' choice, while it is installed and the switch is on. */
    public function completionModel(): ?string
    {
        $chosen = $this->settings()['completion_model'];

        return $chosen !== null && $this->enabled() && in_array($chosen, $this->completionModels(), true) ? $chosen : null;
    }

    public function setCompletionModel(?string $model): void
    {
        if ($model !== null) {
            $model = $this->validModel($model);

            if (! in_array($model, $this->completionModels(), true)) {
                throw new ServerException(__(':model cannot complete code: it was not trained to fill in the middle of a file.', ['model' => $model]));
            }
        }

        $this->keep(['completion_model' => $model]);
    }

    /**
     * What comes at the cursor, between the text before it and the text after: a few lines at
     * the most, from the completion model. Empty when there is nothing to suggest, no model,
     * or the runtime did not answer in time: a completion is never worth an error.
     *
     * It asks for a small context of its own, whatever the service gives the conversations'
     * model: a completion reads the lines around the cursor, and must come back quickly.
     */
    public function complete(string $prefix, string $suffix): string
    {
        $model = $this->completionModel();

        if ($model === null || trim($prefix.$suffix) === '') {
            return '';
        }

        try {
            $text = $this->http()->timeout((int) config('inference.completion_timeout', 12))
                ->post('/api/generate', [
                    'model' => $model,
                    'prompt' => $prefix,
                    'suffix' => $suffix,
                    'stream' => false,
                    'options' => ['num_ctx' => 4096, 'num_predict' => 96, 'temperature' => 0.2, 'top_p' => 0.9],
                ])->throw()->json('response');
        } catch (Throwable) {
            return '';
        }

        return is_string($text) ? rtrim($text) : '';
    }

    /**
     * What the bridge needs to run a turn of the local agent: the model (the conversation's
     * while it is still installed, else the default), where the runtime answers, and the
     * context it gives that model. Null when there is no model to run on.
     *
     * @return array{model: string, inference: array{url: string, context_window: int, token?: string}}|null
     */
    public function forTurn(?string $model): ?array
    {
        $models = collect($this->chatModels())->keyBy('name');
        $name = $model !== null && $models->has($model) ? $model : $this->defaultModel();

        if ($name === null) {
            return null;
        }

        $context = $this->settings()['context_length'];
        $built = $models[$name]['context'] ?? null;

        return [
            'model' => $name,
            'inference' => [
                'url' => $this->url(),
                // never more than the model was built for: the runtime would give it less than Codex counts on
                'context_window' => $built !== null && $built > 0 ? min($context, $built) : $context,
                // a model server elsewhere that asks for a token: it goes with the turn and is kept nowhere in the workspace
                ...($this->token() !== null ? ['token' => $this->token()] : []),
            ],
        ];
    }

    // ----------------------------------------------------------------- changes --

    /**
     * What the install or the download under way last said, from the helper's state file:
     * kind (install, pull), model, status (running, done, failed), percent, detail, error.
     *
     * @return array{kind: string, model: string|null, status: string, percent: int|null, detail: string|null, error: string|null, started_at: string|null, finished_at: string|null}|null
     */
    public function task(): ?array
    {
        $path = (string) config('inference.state');

        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $state = json_decode((string) file_get_contents($path), true);

        if (! is_array($state) || ! is_string($state['kind'] ?? null) || ! is_string($state['status'] ?? null)) {
            return null;
        }

        return [
            'kind' => $state['kind'],
            'model' => is_string($state['model'] ?? null) && $state['model'] !== '' ? $state['model'] : null,
            'status' => $state['status'],
            'percent' => is_numeric($state['percent'] ?? null) ? max(0, min(100, (int) $state['percent'])) : null,
            'detail' => is_string($state['detail'] ?? null) && $state['detail'] !== '' ? $state['detail'] : null,
            'error' => is_string($state['error'] ?? null) && $state['error'] !== '' ? $state['error'] : null,
            'started_at' => is_string($state['started_at'] ?? null) ? $state['started_at'] : null,
            'finished_at' => is_string($state['finished_at'] ?? null) ? $state['finished_at'] : null,
        ];
    }

    public function busy(): bool
    {
        return ($this->task()['status'] ?? null) === 'running';
    }

    /**
     * Install the runtime on this server with the kept settings, and download a first model
     * with it when one is named, and after it the small one the editor completes code with.
     * It runs as a unit of its own: task() says how it goes.
     */
    public function install(?string $model = null, ?string $completion = null): void
    {
        $this->mustManage();
        $model = $model !== null ? $this->validModel($model) : null;
        $completion = $completion !== null ? $this->validModel($completion) : null;

        $this->admin->run('inference-install', [], [
            ...$this->serviceSettings(),
            ...($model !== null ? ['model' => $model] : []),
            ...($completion !== null ? ['also' => $completion] : []),
        ]);

        // on from the start: an administrator who installs it wants it used; the switch turns it off
        $this->keep([
            'enabled' => true,
            ...($model !== null && $this->settings()['model'] === null ? ['model' => $model] : []),
            ...($completion !== null && $this->settings()['completion_model'] === null ? ['completion_model' => $completion] : []),
        ]);
        $this->forget();
    }

    /** Download a model (a tag of the Ollama library), as a unit of its own. */
    public function pull(string $model): void
    {
        $this->mustManage();
        $model = $this->validModel($model);
        $this->admin->run('inference-pull', [], ['model' => $model]);

        // the first model of each kind is the one that kind runs on, until an administrator says otherwise
        if (ModelCatalog::completion($model) !== null) {
            if ($this->settings()['completion_model'] === null) {
                $this->keep(['completion_model' => $model]);
            }
        } elseif ($this->settings()['model'] === null) {
            $this->keep(['model' => $model]);
        }

        $this->forget();
    }

    /** Stop the install or the download under way: what was downloaded stays, and the next download goes on from there. */
    public function cancel(): void
    {
        $this->mustManage();
        $this->admin->run('inference-cancel');
        $this->forget();
    }

    /** Remove a model from the server. The runtime's API does it: no root is needed for what it owns. */
    public function remove(string $model): void
    {
        if ($this->remote() !== null) {
            throw new ServerException(__('The models of a server elsewhere are added and removed there.'));
        }

        $model = $this->validModel($model);

        try {
            $this->http()->send('DELETE', '/api/delete', ['json' => ['model' => $model]])->throw();
        } catch (Throwable $e) {
            throw new ServerException(__(':model could not be removed: :error', ['model' => $model, 'error' => $e->getMessage()]), previous: $e);
        }

        if ($this->settings()['model'] === $model) {
            $this->keep(['model' => null]);
        }

        if ($this->settings()['completion_model'] === $model) {
            $this->keep(['completion_model' => null]);
        }

        $this->forget();
    }

    /** The model new conversations of the local agent start on. */
    public function setDefault(string $model): void
    {
        $model = $this->validModel($model);

        if (! in_array($model, array_column($this->chatModels(), 'name'), true)) {
            throw new ServerException(__(':model is not a model conversations can run on.', ['model' => $model]));
        }

        $this->keep(['model' => $model]);
    }

    public function enable(bool $on): void
    {
        $this->keep(['enabled' => $on]);
    }

    /**
     * Keep the service's settings and, on a server Studio manages, apply them: the runtime
     * restarts, and the models load again with the new context at their next turn.
     *
     * @param  array{context_length?: int, keep_alive?: string, parallel?: int, compact_cache?: bool}  $values
     */
    public function configure(array $values): void
    {
        $this->keep(array_intersect_key($values, array_flip(['context_length', 'keep_alive', 'parallel', 'compact_cache'])));

        if ($this->managed() && $this->installed()) {
            $this->admin->run('inference-configure', [], $this->serviceSettings());
        }

        $this->forget();
    }

    /** Take the runtime off this server; with $purge, its models too. Conversations on it stay, to read. */
    public function uninstall(bool $purge = false): void
    {
        $this->mustManage();
        $this->admin->run('inference-uninstall', [], ['purge' => $purge]);
        $this->keep(['enabled' => false]);
        $this->forget();
    }

    /** What was read of the runtime is asked again at the next look. */
    public function forget(): void
    {
        Cache::forget('inference:server');
        Cache::forget('inference:version');
        Cache::forget('inference:models');
    }

    /**
     * The settings the service runs with, as the helper takes them.
     *
     * @return array{context_length: int, keep_alive: string, parallel: int, compact_cache: bool}
     */
    private function serviceSettings(): array
    {
        return array_intersect_key($this->settings(), array_flip(['context_length', 'keep_alive', 'parallel', 'compact_cache']));
    }

    private function validModel(string $model): string
    {
        $model = trim($model);

        if (! preg_match(self::MODEL, $model)) {
            throw new ServerException(__('That does not look like a model of the Ollama library (for example qwen3-coder:30b).'));
        }

        return $model;
    }

    private function mustManage(): void
    {
        if ($this->remote() !== null) {
            throw new ServerException(__('Studio is connected to a model server elsewhere (:url): its runtime and its models are managed there. Disconnect it to install Ollama on this server.', ['url' => $this->url()]));
        }

        if (! $this->managed()) {
            throw new ServerException(__('This Studio is a local installation: install Ollama on this computer yourself, and Studio uses what answers at :url.', ['url' => $this->url()]));
        }
    }

    private function http(): PendingRequest
    {
        return $this->client($this->url(), $this->token());
    }

    /** A request to a model server: this one's or another's, with the token that one asks for. */
    private function client(string $url, ?string $token): PendingRequest
    {
        $request = Http::baseUrl($url)->acceptJson()->asJson()->connectTimeout(3)->timeout((int) config('inference.timeout', 5));

        return $token !== null ? $request->withToken($token) : $request;
    }
}
