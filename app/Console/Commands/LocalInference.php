<?php

namespace App\Console\Commands;

use App\Inference\Inference;
use App\Inference\ModelCatalog;
use App\Server\ServerException;
use Illuminate\Console\Command;

/**
 * Local inference from the command line: what the installer runs when its
 * wizard is answered yes, and what an administrator on the server can run
 * instead of opening Administration → Local inference.
 *
 *   studio:inference                              where things are
 *   studio:inference recommend                    the model that fits this server
 *   studio:inference install                      the runtime and that model
 *   studio:inference install --model=gpt-oss:20b  the runtime and this one
 *   studio:inference install --model=none         the runtime alone
 *   studio:inference pull --model=qwen3-coder:30b one more model
 */
class LocalInference extends Command
{
    protected $signature = 'studio:inference
        {action=status : status, recommend, install or pull}
        {--model=recommended : A tag of the Ollama library; with install also "recommended" (the one that fits this server) or "none"}';

    protected $description = 'Install and look after the open models this server runs itself';

    public function handle(Inference $inference): int
    {
        try {
            return match ($this->argument('action')) {
                'status' => $this->status($inference),
                'recommend' => $this->recommend($inference),
                'install' => $this->install($inference),
                'pull' => $this->pull($inference),
                default => $this->unknown(),
            };
        } catch (ServerException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function status(Inference $inference): int
    {
        $version = $inference->version();
        $task = $inference->task();

        $this->line('Runtime:  '.($version !== null ? "Ollama {$version} at {$inference->url()}" : ($inference->installed() ? 'Ollama, installed but not answering' : 'not installed')));
        $this->line('Server:   '.$inference->hardware()->summary());
        $this->line('People:   '.($inference->enabled() ? 'may use it' : 'not offered it'));
        $this->line('Default:  '.($inference->defaultModel() ?? 'no model that can use tools yet'));
        $this->line('Editor:   '.($inference->completionModel() ?? 'no code completion'));

        foreach ($inference->models() as $model) {
            $this->line('  '.$model['name'].($model['tools'] ? '' : '  (no tools)'));
        }

        if ($task !== null && $task['status'] !== 'done') {
            $this->line(match ($task['status']) {
                'running' => 'Now:      '.($task['kind'] === 'install' ? 'installing' : 'downloading '.$task['model']).($task['percent'] !== null ? " ({$task['percent']}%)" : ''),
                default => 'Last:     '.($task['error'] ?? 'failed'),
            });
        }

        return self::SUCCESS;
    }

    private function recommend(Inference $inference): int
    {
        $model = ModelCatalog::recommended($inference->hardware());

        if ($model === null) {
            $this->error('None of the suggested models fits this server ('.$inference->hardware()->summary().'): they start at 8 GB of memory.');

            return self::FAILURE;
        }

        $this->line($model['id']);

        return self::SUCCESS;
    }

    private function install(Inference $inference): int
    {
        $wanted = (string) $this->option('model');
        $model = match ($wanted) {
            'none', '' => null,
            'recommended' => ModelCatalog::recommended($inference->hardware())['id'] ?? null,
            default => $wanted,
        };

        $completion = $model !== null ? (ModelCatalog::recommendedCompletion($inference->hardware())['id'] ?? null) : null;
        $inference->install($model, $completion);

        $this->info($model !== null
            ? "Installing Ollama, then {$model}".($completion !== null ? " and {$completion} for the editor" : '').': it goes on in the background. Administration → Local inference follows it.'
            : ($wanted === 'recommended'
                ? 'Installing Ollama. None of the suggested models fits this server ('.$inference->hardware()->summary().'): choose one in Administration → Local inference.'
                : 'Installing Ollama: it goes on in the background. Choose a model in Administration → Local inference.'));

        return self::SUCCESS;
    }

    private function pull(Inference $inference): int
    {
        $model = (string) $this->option('model');

        if ($model === '' || $model === 'recommended') {
            $model = (string) (ModelCatalog::recommended($inference->hardware())['id'] ?? '');
        }

        $inference->pull($model);
        $this->info("Downloading {$model}: it goes on in the background. Administration → Local inference follows it.");

        return self::SUCCESS;
    }

    private function unknown(): int
    {
        $this->error('Unknown action: status, recommend, install or pull.');

        return self::FAILURE;
    }
}
