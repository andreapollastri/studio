<?php

namespace App\Livewire\Studio;

use App\Actions\Studio\DecidePermission;
use App\Actions\Studio\StartTurn;
use App\Agents\Agent;
use App\Bridge\BridgeClient;
use App\Bridge\BridgeException;
use App\Claude\AllowRules;
use App\Enums\ConversationStatus;
use App\Events\ConversationUpdated;
use App\Inference\Inference;
use App\Inference\ModelCatalog;
use App\Livewire\Studio\Concerns\AttachesFiles;
use App\Livewire\Studio\Concerns\ShowsTheConversation;
use App\Livewire\Studio\Concerns\SteersTheAgent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\PermissionRequest;
use App\Models\PermissionRule;
use App\Workspaces\Sandboxes;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

class Chat extends Component
{
    use AttachesFiles;
    use AuthorizesRequests;
    use ShowsTheConversation;
    use SteersTheAgent;

    public Conversation $conversation;

    public string $draft = '';

    public bool $showTools = false;

    public string $model = '';

    /** claude, cursor, codex or local, for this conversation. */
    public string $agent = 'claude';

    public string $effort = '';

    public string $mode = 'default';

    /** The conversation's mode as last drawn: when it moves by itself, the choice above follows. */
    #[Locked]
    public string $savedMode = 'default';

    /**
     * Answers to Claude's questions (AskUserQuestion), by question index: a label, or labels for a multiple choice.
     *
     * @var array<int, string|list<string>>
     */
    public array $choices = [];

    /**
     * The person's own words for a question, instead of (or, on a multiple choice, besides) the options.
     *
     * @var array<int, string>
     */
    public array $others = [];

    /** The dot this conversation showed last: when it changes, the list on the left is told. */
    #[Locked]
    public string $signal = '';

    /** The sandbox's status last drawn: when it moves, the pane on the right is told. */
    #[Locked]
    public ?string $sandboxStatus = null;

    /**
     * The sandbox's working tree and its distance from the workspace's branch, read when a turn ends.
     *
     * @var array<string, mixed>|null
     */
    public ?array $sandboxInfo = null;

    public function mount(Conversation $conversation): void
    {
        $this->authorize('view', $conversation);
        $this->conversation = $conversation;
        $this->model = (string) $conversation->model;
        $this->effort = (string) $conversation->effort;
        $this->mode = $this->savedMode = $conversation->permission_mode;
        $this->agent = $conversation->runsOn()->value;
        $this->signal = $conversation->signal();
        $this->sandboxStatus = $conversation->sandboxStatus();
        $this->readSandbox();
    }

    /** The model list changes with the agent: drop a choice the other side does not offer. */
    public function updatedAgent(string $value): void
    {
        $agent = Agent::of($value);
        $ids = array_column($this->availableModelsFor($agent->value), 'id');

        if (! in_array($this->model, $ids, true)) {
            $this->model = '';
        }

        if (! $agent->hasEffort()) {
            $this->effort = '';
        }
    }

    /**
     * Model, effort, mode and agent apply from the next message on. Claude
     * resumes its session. Switching agent starts the other CLI fresh: it
     * cannot resume a session it did not write.
     */
    public function saveSettings(): void
    {
        $this->authorize('update', $this->conversation);

        $offered = array_map(fn (Agent $agent) => $agent->value, Agent::offeredTo(auth()->user()));
        $this->validate(['agent' => ['required', Rule::in(array_unique([...$offered, $this->conversation->runsOn()->value]))]]);

        $agent = Agent::of($this->agent);
        $models = array_column($this->availableModelsFor($agent->value), 'id');
        $modes = $this->allowedModes();

        $this->validate([
            'model' => ['nullable', Rule::in($models)],
            'effort' => ['nullable', Rule::in(array_keys((array) config('studio.efforts', [])))],
            'mode' => ['required', Rule::in($modes)],
        ], [
            'mode.in' => __('Your role cannot use this mode.'),
        ]);

        $switching = $agent !== $this->conversation->runsOn();

        $this->conversation->forceFill([
            'agent' => $agent->value,
            'model' => $this->model !== '' ? $this->model : null,
            // Cursor encodes the effort in the model id when it matters.
            'effort' => $agent->hasEffort() && $this->effort !== '' ? $this->effort : null,
            'permission_mode' => $this->mode,
            // another agent starts fresh: how full the first one's memory was says nothing of it
            ...($switching ? ['agent_session_id' => null, 'last_result' => null] : []),
        ])->save();

        if (! $switching) {
            $this->applyMode();
        }

        Flux::modal('chat-settings')->close();
        Flux::toast(variant: 'success', text: __('Settings apply from the next message.'));
    }

    /**
     * The conversation goes on with the model this server runs itself: the way out when a
     * provider does not answer (a limit reached, an outage, a sign-in that expired), and the
     * direct way for whoever wants this one on the server, whatever else they have connected
     * ("Go local" under the chat). It starts fresh there, as with any change of agent; the
     * messages stay on the page.
     */
    public function continueOnLocal(): void
    {
        $this->authorize('update', $this->conversation);

        $inference = app(Inference::class);

        if ($this->conversation->isBusy()) {
            Flux::toast(variant: 'warning', text: __('The agent is working: wait for it, or stop it, then go to the local model.'));

            return;
        }

        if (! $inference->ready()) {
            Flux::toast(variant: 'warning', text: __('Local inference is not available on this server right now.'));

            return;
        }

        $this->conversation->forceFill([
            'agent' => Agent::Local->value,
            'model' => null,
            'effort' => null,
            'agent_session_id' => null,
            'last_result' => null,
            'status' => ConversationStatus::Idle,
        ])->save();

        $this->agent = Agent::Local->value;
        $this->model = '';
        $this->effort = '';
        $this->reload();

        Flux::toast(variant: 'success', text: __('This conversation goes on with the local model (:model). It starts fresh there: say where you were.', ['model' => (string) $inference->defaultModel()]));
    }

    /**
     * The modes this person may choose, as the agent reads them: Claude and Cursor ask or
     * act; the agents on Codex's command line cannot ask, so each mode is a sandbox.
     *
     * @return array<string, array{label: string, hint: string}>
     */
    private function modesFor(Agent $agent): array
    {
        $modes = array_intersect_key((array) config('studio.modes', []), array_flip($this->allowedModes()));

        if ($agent->onCodex()) {
            foreach ((array) config('studio.codex_modes', []) as $mode => $definition) {
                if (isset($modes[$mode])) {
                    $modes[$mode] = [...$modes[$mode], ...$definition];
                }
            }
        }

        return $modes;
    }

    /** @return list<string> */
    public function allowedModes(): array
    {
        $modes = (array) config('studio.modes_by_role.'.(auth()->user()->roleIn($this->conversation->workspace->project)->value ?? 'client'), []);

        return array_values(array_unique([...$modes, $this->conversation->permission_mode]));
    }

    /**
     * Something was stored: the browser asks once per burst of the conversation's broadcasts
     * (resources/js/chat-stream.js, which also shows the text as it is typed), and every few
     * seconds while the agent works, for when no websocket is around.
     */
    public function poll(): void
    {
        // healing may start the owner's queued message: only the owner's own page does it
        if (auth()->user()->can('update', $this->conversation)) {
            $this->healIfStuck();
        }

        $this->reload();
    }

    /**
     * Studio still says "working" but the bridge has nothing running (a missed result, a
     * restarted bridge): free the conversation so the person can write, and send any follow-up.
     */
    private function healIfStuck(): void
    {
        if (! $this->conversation->isBusy() || $this->conversation->pendingPermission()) {
            return;
        }

        // Only when quiet for a while: avoid a bridge round-trip on every text-delta refresh.
        if ($this->conversation->last_activity_at !== null && $this->conversation->last_activity_at->gt(now()->subSeconds(45))) {
            return;
        }

        try {
            $snapshot = (new BridgeClient($this->conversation->workspace))->session($this->conversation);
            $idle = ($snapshot['state'] ?? null) === 'idle';
        } catch (BridgeException $e) {
            // Unknown to the bridge: nothing is running there either.
            $idle = $e->getCode() === 404;
        }

        if (! $idle) {
            return;
        }

        $this->conversation->setStatus(ConversationStatus::Idle);
        ConversationUpdated::dispatch($this->conversation->uuid, 'status', ['status' => ConversationStatus::Idle->value]);
        app(StartTurn::class)->flushFollowUp($this->conversation);
    }

    /** Started or stopped from the header: the composer opens or closes with it. */
    #[On('workspace-updated')]
    public function onWorkspaceUpdated(): void
    {
        $this->conversation->workspace->refresh();
    }

    public function send(StartTurn $start): void
    {
        $this->authorize('update', $this->conversation);

        $this->validate(['draft' => [$this->attached === [] ? 'required' : 'nullable', 'string', 'max:20000']]);

        try {
            $start->handle($this->conversation, $this->draft, $this->attached);
        } catch (InvalidArgumentException $e) {
            $this->addError('draft', $e->getMessage());

            return;
        }

        $this->draft = '';
        $this->attached = [];
        $this->reload();
    }

    /** Drop the waiting follow-up without sending it. */
    public function clearFollowUp(): void
    {
        $this->authorize('update', $this->conversation);

        $this->conversation->forceFill(['follow_up' => null, 'follow_up_files' => null])->save();
        $this->reload();
    }

    /**
     * Stop the current turn and send the queued follow-up, with the draft after it, as soon as the
     * agent is free: the draft joins the queue, it does not replace it.
     */
    public function sendNow(StartTurn $start): void
    {
        $this->authorize('update', $this->conversation);

        $draft = trim($this->draft);
        $waiting = trim((string) $this->conversation->follow_up);

        if ($draft === '' && $waiting === '' && $this->attached === []) {
            $this->addError('draft', __('The message is empty.'));

            return;
        }

        if (strlen($waiting) + strlen($draft) > 20000) {
            $this->addError('draft', __('The message is too long.'));

            return;
        }

        if (($draft !== '' || $this->attached !== []) && ! $start->queue($this->conversation, $draft, files: $this->attached)) {
            $this->conversation->refresh();
            $start->queue($this->conversation, $draft, force: true, files: $this->attached);
        }

        $this->draft = '';
        $this->attached = [];

        if ($this->conversation->isBusy()) {
            try {
                $snapshot = (new BridgeClient($this->conversation->workspace))->interrupt($this->conversation);
                Flux::toast(text: __('Asked :agent to stop; your message sends next.', ['agent' => $this->conversation->agentLabel()]));

                // A turn was stopped: its result comes on the callback and starts the follow-up
                // from there. Nothing was running: no event will come, so free it here.
                if (($snapshot['state'] ?? null) === 'idle' && ($snapshot['interrupted'] ?? false) !== true && ! $this->conversation->pendingPermission()) {
                    $this->conversation->setStatus(ConversationStatus::Idle);
                    ConversationUpdated::dispatch($this->conversation->uuid, 'status', ['status' => ConversationStatus::Idle->value]);
                }
            } catch (BridgeException $e) {
                $this->conversation->messages()->create([
                    'role' => Message::ROLE_SYSTEM,
                    'kind' => Message::KIND_NOTICE,
                    'content' => $e->getMessage(),
                    'payload' => ['level' => 'error'],
                ]);
                $this->conversation->setStatus(ConversationStatus::Failed);
                Flux::toast(variant: 'danger', text: $e->getMessage());
            }
        }

        $this->conversation->refresh();

        if (! $this->conversation->isBusy()) {
            try {
                $start->flushFollowUp($this->conversation);
            } catch (InvalidArgumentException $e) {
                $this->addError('draft', $e->getMessage());
            }
        }

        $this->reload();
    }

    /**
     * The person is about to write: the bridge starts the CLI for the next turn now, after this
     * response has gone, so Enter does not wait for it to boot. Nothing when it could not be used.
     */
    public function warm(): void
    {
        $this->authorize('update', $this->conversation);

        $conversation = $this->conversation;

        if (! $conversation->workspace->isRunning() || $conversation->isBusy() || ! $conversation->acceptsMessages()) {
            return;
        }

        app()->terminating(fn () => rescue(fn () => (new BridgeClient($conversation->workspace))->warm($conversation), report: false));
    }

    /**
     * What "/" offers in the input: the skills and commands this conversation can start, read
     * through the bridge at most once a minute, or why they could not be read (the menu says it,
     * instead of an empty list that looks like there are none).
     *
     * @return array{skills: list<array{name: string, description: string, source: string, argument_hint?: string}>, error: string|null}
     */
    public function skills(): array
    {
        $this->authorize('update', $this->conversation);

        $conversation = $this->conversation;

        if (! $conversation->workspace->isRunning()) {
            return ['skills' => [], 'error' => __('The workspace is not running.')];
        }

        // a bridge that does not answer leaves nothing in the cache: the next "/" asks again
        try {
            $skills = Cache::remember('studio.skills.'.$conversation->id, 60, fn () => (new BridgeClient(
                $conversation->workspace,
                $conversation->isSandboxed() ? $conversation->sandboxName() : null,
            ))->skills($conversation));
        } catch (Throwable $e) {
            // the bridge, or anything on the way to it (the conversation's Claude account): logged, and said
            report($e);

            return ['skills' => [], 'error' => __('The skills could not be read: :reason', ['reason' => $e->getMessage()])];
        }

        return ['skills' => [...$this->builtInCommands($skills), ...$skills], 'error' => null];
    }

    /**
     * The commands Claude Code has of its own, among those its session says it takes: the ones that
     * mean something here, each once (a skill of the repository with the same name wins).
     *
     * @param  list<array{name: string, description: string, source: string, argument_hint?: string}>  $skills
     * @return list<array{name: string, description: string, source: string}>
     */
    private function builtInCommands(array $skills): array
    {
        if ($this->conversation->runsOn() !== Agent::Claude) {
            return [];
        }

        $taken = array_column($skills, 'name');
        $known = array_filter(
            (array) config('studio.claude_commands', []),
            fn (string $name) => in_array($name, (array) ($this->conversation->runtime['commands'] ?? []), true) && ! in_array($name, $taken, true),
            ARRAY_FILTER_USE_KEY,
        );

        return array_map(fn (string $name, string $description) => ['name' => $name, 'description' => __($description), 'source' => 'Claude Code'], array_keys($known), array_values($known));
    }

    public function allow(string $permissionId, DecidePermission $decide): void
    {
        $this->decide($permissionId, true, $decide);
    }

    /** Not allowed; with a reason, the agent reads it and goes on from there. */
    public function deny(string $permissionId, DecidePermission $decide, string $because = ''): void
    {
        $because = trim(Str::limit($because, 4000));

        $this->decide($permissionId, false, $decide, message: $because !== '' ? $because : null);
    }

    /** Allowed, and never asked again on this project: the rule Claude Code suggested, or Studio's for the command. */
    public function allowAlways(string $permissionId, DecidePermission $decide): void
    {
        $request = $this->conversation->permissionRequests()->where('uuid', $permissionId)->firstOrFail();

        $this->decide($permissionId, true, $decide, AllowRules::suggest($request));
    }

    /** A rule added with "Always allow" goes: that action asks again from the next message. */
    public function forgetRule(string $ruleId): void
    {
        $this->authorize('update', $this->conversation);

        PermissionRule::query()
            ->where('uuid', $ruleId)
            ->where('user_id', $this->conversation->user_id)
            ->where('project_id', $this->conversation->workspace->project_id)
            ->delete();
    }

    /** Claude's questions answered: every question needs a choice or the person's own words. */
    public function answer(string $permissionId, DecidePermission $decide): void
    {
        $this->authorize('update', $this->conversation);

        $request = $this->conversation->permissionRequests()->where('uuid', $permissionId)->firstOrFail();
        $answers = [];
        $this->resetErrorBag();

        foreach ($request->questions() as $i => $question) {
            $labels = array_column($question['options'], 'label');
            $picked = array_values(array_intersect($labels, array_map('strval', (array) ($this->choices[$i] ?? []))));
            $own = trim((string) ($this->others[$i] ?? ''));

            if ($own !== '') {
                $picked = $question['multiSelect'] ? [...$picked, $own] : [$own];
            }

            if ($picked === []) {
                $this->addError("choices.{$i}", __('Choose an answer, or write your own.'));

                continue;
            }

            // what Claude Code itself sends: the label, or the labels comma separated
            $answers[$question['question']] = implode(', ', $question['multiSelect'] ? $picked : [$picked[0]]);
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            // the questions show one at a time: open the first one still without an answer
            $missing = (int) Str::after((string) array_key_first($this->getErrorBag()->messages()), 'choices.');
            $this->dispatch('question-step', step: $missing);

            return;
        }

        try {
            $decide->handle($request, auth()->user(), true, null, $answers);
        } catch (InvalidArgumentException $e) {
            Flux::toast(variant: 'warning', text: $e->getMessage());
        }

        $this->reset('choices', 'others');
        $this->reload();
    }

    /** No answer: Claude goes on with its own judgement instead of waiting. */
    public function skip(string $permissionId, DecidePermission $decide): void
    {
        $this->authorize('update', $this->conversation);

        $request = $this->conversation->permissionRequests()->where('uuid', $permissionId)->firstOrFail();

        try {
            $decide->handle($request, auth()->user(), false, 'The person skipped these questions: go on with your own judgement and say what you chose.');
        } catch (InvalidArgumentException $e) {
            Flux::toast(variant: 'warning', text: $e->getMessage());
        }

        $this->reset('choices', 'others');
        $this->reload();
    }

    /** Commit what the sandbox holds and merge its branch into the branch the workspace is on. */
    public function mergeSandbox(Sandboxes $sandboxes): void
    {
        $this->sandboxAction(function () use ($sandboxes): void {
            $state = $sandboxes->merge($this->conversation);
            Flux::toast(variant: 'success', text: __('Merged :branch into :into in your workspace.', ['branch' => $this->conversation->sandbox['branch'], 'into' => $state['branch'] ?? __('your branch')]));
            $this->dispatch('chat-updated');
        });
    }

    /** Commit what the sandbox holds and push its branch, for a pull request on the git host. */
    public function pushSandbox(Sandboxes $sandboxes): void
    {
        $this->sandboxAction(function () use ($sandboxes): void {
            $sandboxes->push($this->conversation);
            Flux::toast(variant: 'success', text: __('Pushed :branch: open a pull request from it on the git host.', ['branch' => $this->conversation->sandbox['branch']]));
        });
    }

    /** Remove the sandbox: the conversation stays to read; its branch stays unless it is discarded. */
    public function removeSandbox(Sandboxes $sandboxes, bool $deleteBranch = false): void
    {
        $this->authorize('update', $this->conversation);

        if ($this->conversation->isBusy()) {
            Flux::toast(variant: 'warning', text: __(':Agent is still working in the sandbox: wait for it, or interrupt it.', ['agent' => $this->conversation->agentLabel()]));

            return;
        }

        $sandboxes->discard($this->conversation, $deleteBranch);
        Flux::modal('remove-sandbox')->close();
        $this->reload();
    }

    public function retrySandbox(Sandboxes $sandboxes): void
    {
        $this->authorize('update', $this->conversation);
        $sandboxes->retry($this->conversation);
        $this->reload();
    }

    private function sandboxAction(callable $action): void
    {
        $this->authorize('update', $this->conversation);

        try {
            $action();
        } catch (InvalidArgumentException|BridgeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }

        $this->reload();
    }

    private function readSandbox(): void
    {
        $this->sandboxInfo = $this->conversation->sandboxReady() && ! $this->conversation->isBusy()
            ? app(Sandboxes::class)->state($this->conversation)
            : null;
    }

    public function interrupt(): void
    {
        $this->authorize('update', $this->conversation);

        try {
            $snapshot = (new BridgeClient($this->conversation->workspace))->interrupt($this->conversation);
            Flux::toast(text: __('Asked :agent to stop.', ['agent' => $this->conversation->agentLabel()]));

            // Nothing was running on the bridge: no event will come to free the conversation, so do it here
            // (a turn Claude started on its own and Studio never saw end, for one).
            if (($snapshot['state'] ?? null) === 'idle' && ($snapshot['interrupted'] ?? false) !== true && $this->conversation->isBusy() && ! $this->conversation->pendingPermission()) {
                $this->conversation->setStatus(ConversationStatus::Idle);
                ConversationUpdated::dispatch($this->conversation->uuid, 'status', ['status' => ConversationStatus::Idle->value]);
                app(StartTurn::class)->flushFollowUp($this->conversation);
            }
        } catch (BridgeException $e) {
            // The bridge is gone, so no turn is running anywhere: let the person write again.
            $this->conversation->messages()->create([
                'role' => Message::ROLE_SYSTEM,
                'kind' => Message::KIND_NOTICE,
                'content' => $e->getMessage(),
                'payload' => ['level' => 'error'],
            ]);
            $this->conversation->setStatus(ConversationStatus::Failed);

            Flux::toast(variant: 'danger', text: $e->getMessage());
            app(StartTurn::class)->flushFollowUp($this->conversation);
        }

        $this->reload();
    }

    #[Computed]
    public function pending(): ?PermissionRequest
    {
        return $this->conversation->pendingPermission();
    }

    private function decide(string $permissionId, bool $allow, DecidePermission $decide, ?string $always = null, ?string $message = null): void
    {
        $this->authorize('update', $this->conversation);

        $request = $this->conversation->permissionRequests()->where('uuid', $permissionId)->firstOrFail();

        try {
            $decide->handle($request, auth()->user(), $allow, $message, always: $always);
        } catch (InvalidArgumentException $e) {
            Flux::toast(variant: 'warning', text: $e->getMessage());
        }

        $this->reload();
    }

    private function reload(): void
    {
        $wasBusy = $this->conversation->isBusy();
        $this->conversation->refresh();
        $this->forgetDrawn();

        // the agent changed it (a plan approved, plan mode entered): not while the person is choosing another
        if ($this->savedMode !== $this->conversation->permission_mode) {
            $this->mode = $this->savedMode = $this->conversation->permission_mode;
        }

        $this->dispatch('chat-updated');

        if ($this->signal !== $this->conversation->signal()) {
            $this->signal = $this->conversation->signal();
            $this->dispatch('conversation-signal');
        }

        if ($this->sandboxStatus !== $this->conversation->sandboxStatus()) {
            $this->sandboxStatus = $this->conversation->sandboxStatus();
            $this->dispatch('sandbox-updated');
            $this->readSandbox();
        } elseif ($this->conversation->sandboxReady() && ($wasBusy || $this->sandboxInfo === null) && ! $this->conversation->isBusy()) {
            // a turn just ended: what it changed in the sandbox
            $this->readSandbox();
        }
    }

    public function render(): View
    {
        $owner = $this->conversation->user;
        $project = $this->conversation->workspace->project;
        $pending = $this->pending();

        return view('livewire.studio.chat', [
            'canChat' => auth()->user()->can('chat', $this->conversation->workspace->project) && $this->conversation->user_id === auth()->id(),
            'models' => $this->availableModelsFor($this->agent),
            'agents' => Agent::offeredTo(auth()->user()),
            // the way out when the conversation's provider failed: the server's own model, where there is one
            'localFallback' => $this->conversation->status === ConversationStatus::Failed
                && $this->conversation->runsOn() !== Agent::Local
                && app(Inference::class)->ready(),
            'efforts' => (array) config('studio.efforts', []),
            'modes' => $this->modesFor(Agent::of($this->agent)),
            // the mode button under the input: the modes as the conversation's own agent reads them
            'quickModes' => $this->modesFor($this->conversation->runsOn()),
            'waiting' => $pending === null ? 0 : $this->conversation->permissionRequests()->where('status', 'pending')->count(),
            'troubledServers' => $this->troubledServers(),
            'onAgent' => Agent::of($this->agent),
            'mcpNames' => array_keys((new BridgeClient($this->conversation->workspace))->mcpServers($this->conversation) ?? []),
            'browser' => $this->conversation->workspace->project->agentSettings()['browser'],
            // "Always allow" on the card, and what runs without asking, in the settings
            'alwaysRule' => $pending !== null ? AllowRules::suggest($pending) : null,
            'roleRules' => AllowRules::forRole($owner, $project),
            'toolkitSkills' => $project->framework->skillsFolder(),
            'ownRules' => PermissionRule::query()->where('user_id', $owner->id)->where('project_id', $project->id)->orderBy('id')->get(),
        ]);
    }

    /**
     * Models for the settings picker: what the bridge reports for this agent (Cursor
     * account / Codex catalogue / Claude API or aliases), with config/studio.php as a quiet
     * fallback; for the local agent, the models installed on the server.
     *
     * @return list<array{id: string, label: string, hint?: string}>
     */
    public function availableModelsFor(string $agent): array
    {
        $agent = Agent::of($agent)->value;

        if ($agent === Agent::Local->value) {
            return $this->withSavedModel($this->localModels(), $agent);
        }

        /** @var list<array{id: string, label: string, hint?: string}> $fallback */
        $fallback = array_values((array) config(match ($agent) {
            'cursor' => 'studio.cursor_models',
            'codex' => 'studio.codex_models',
            default => 'studio.models',
        }, []));

        if (! $this->conversation->workspace->isRunning()) {
            return $this->withSavedModel($fallback, $agent);
        }

        $key = 'studio.models.'.$this->conversation->id.'.'.$agent;

        try {
            // The list does not depend on the folder: no sandbox header, so a sandbox still being
            // made (or gone) does not answer 404 on every render.
            /** @var list<array{id: string, label: string, hint?: string}> $listed */
            $listed = Cache::remember($key, 120, function () use ($agent, $fallback) {
                $models = (new BridgeClient($this->conversation->workspace))->models($this->conversation, $agent);

                return $models !== [] ? $this->mergeModels($models, $fallback, $agent) : $fallback;
            });
        } catch (Throwable $e) {
            // kept a little too, so a bridge that is down (or a CLI that hangs) is not asked on every render
            Cache::put($key, $fallback, 45);
            report($e);

            return $this->withSavedModel($fallback, $agent);
        }

        return $this->withSavedModel($listed, $agent);
    }

    /**
     * The bridge's list, with Studio's curated label and hint where config has the same id. For
     * Claude, config's full ids follow the ones the bridge did not list: a subscription only
     * gets the aliases back, and a pinned version must stay choosable. Cursor's list is the
     * account's own, so config adds nothing the account may not use.
     *
     * @param  list<array{id: string, label: string, hint?: string}>  $models
     * @param  list<array{id: string, label: string, hint?: string}>  $fallback
     * @return list<array{id: string, label: string, hint?: string}>
     */
    private function mergeModels(array $models, array $fallback, string $agent): array
    {
        $byId = [];
        foreach ($fallback as $row) {
            $byId[$row['id']] = $row;
        }

        $merged = array_map(function (array $model) use ($byId): array {
            $known = $byId[$model['id']] ?? null;
            if ($known === null) {
                return $model;
            }

            $hint = $known['hint'] ?? $model['hint'] ?? null;

            return [
                'id' => $model['id'],
                'label' => $known['label'],
                ...($hint !== null ? ['hint' => $hint] : []),
            ];
        }, $models);

        if ($agent === 'claude') {
            $listed = array_column($merged, 'id');

            foreach ($fallback as $row) {
                if (! in_array($row['id'], $listed, true)) {
                    $merged[] = $row;
                }
            }
        }

        return $merged;
    }

    /**
     * The models of the server a conversation can run on, the administrators' default first
     * (an empty id follows it, whatever it becomes), each with what it is.
     *
     * @return list<array{id: string, label: string, hint?: string}>
     */
    private function localModels(): array
    {
        $inference = app(Inference::class);
        $default = $inference->defaultModel();
        $models = [['id' => '', 'label' => $default !== null ? __('Server default (:model)', ['model' => $default]) : __('Server default')]];

        foreach ($inference->chatModels() as $model) {
            $known = ModelCatalog::find($model['name']);
            $hint = implode(' · ', array_filter([$model['parameters'], $model['size'] > 0 ? Number::fileSize($model['size']) : null]));
            $models[] = [
                'id' => $model['name'],
                'label' => $known !== null ? $known['name'] : $model['name'],
                ...($hint !== '' ? ['hint' => $hint] : []),
            ];
        }

        return $models;
    }

    /**
     * The model the conversation already runs on stays in the list (and valid) even when the
     * agent no longer lists it: changing only the mode must not fail on the model.
     *
     * @param  list<array{id: string, label: string, hint?: string}>  $models
     * @return list<array{id: string, label: string, hint?: string}>
     */
    private function withSavedModel(array $models, string $agent): array
    {
        $saved = (string) $this->conversation->model;
        $savedAgent = $this->conversation->runsOn()->value;

        if ($saved === '' || $savedAgent !== $agent || in_array($saved, array_column($models, 'id'), true)) {
            return $models;
        }

        $models[] = ['id' => $saved, 'label' => $saved, 'hint' => __('no longer listed')];

        return $models;
    }
}
