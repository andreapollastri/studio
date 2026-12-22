{{-- Model & mode: what the conversation runs on, and what may run without asking --}}
<flux:modal name="chat-settings" class="md:w-[28rem]">
    <form wire:submit="saveSettings" class="space-y-5">
        <div>
            <flux:heading size="lg">{{ __('Model & mode') }}</flux:heading>
            <flux:text class="mt-1">{{ __('For this conversation, from the next message on. An agent keeps this conversation’s memory when you change model or mode. Switching agent starts the other one fresh: the messages stay here.') }}</flux:text>
        </div>
        <flux:radio.group wire:model.live="agent" :label="__('Agent')">
            @foreach ($agents as $option)
                <flux:radio :value="$option->value" :label="$option->label()" :description="match ($option) {
                    \App\Agents\Agent::Claude => __('Claude Code, with the model, effort and permission cards below.'),
                    \App\Agents\Agent::Cursor => __('Cursor’s CLI on your subscription: model below, its own modes, project MCP approved automatically.'),
                    \App\Agents\Agent::Codex => __('OpenAI’s Codex CLI on your ChatGPT plan or API key: model and effort below, each mode a sandbox.'),
                    \App\Agents\Agent::Local => __('An open model on this server: no account, nothing leaves the server. Slower and less sharp than the others; there when they are not.'),
                }" />
            @endforeach
        </flux:radio.group>
        <flux:select wire:model="model" :label="__('Model')" :description="match ($onAgent) {
            \App\Agents\Agent::Cursor => __('What Cursor’s CLI runs; Auto leaves the account default. Your plan must allow the choice.'),
            \App\Agents\Agent::Codex => __('What Codex runs from the next message; Default leaves your account’s own. Your plan or key must allow the choice.'),
            \App\Agents\Agent::Local => __('The models installed on this server (Administration → Local inference). Server default follows the administrators’ choice.'),
            default => __('What Claude Code runs from the next message. “Latest” always follows your provider’s newest of that family.'),
        }">
            @foreach ($models as $option)
                <flux:select.option value="{{ $option['id'] }}">{{ $option['label'] }}@if (! empty($option['hint'])) — {{ $option['hint'] }}@endif</flux:select.option>
            @endforeach
        </flux:select>
        @if ($onAgent->hasEffort())
        <flux:select wire:model="effort" :label="__('Effort')" :description="$onAgent === \App\Agents\Agent::Local
            ? __('How long the model thinks before it answers, for the models that think. Default follows the model; lower is quicker.')
            : __('How hard the model thinks. Extra high is for long agentic coding; Max is the deepest. Default follows the model.')">
            @foreach ($efforts as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
        @else
            <flux:text class="text-xs">{{ __('Cursor has no separate effort control here: some model ids already embed it. Plan only is Cursor’s plan mode; Ask before actions is ask mode; the other modes let Cursor act (`--force`), with the workspace sandbox off and MCP servers approved.') }}</flux:text>
        @endif
        <flux:radio.group wire:model="mode" :label="__('Mode')">
            @foreach ($modes as $value => $definition)
                <flux:radio :value="$value" :label="$definition['label']" :description="$definition['hint']" />
            @endforeach
        </flux:radio.group>
        <flux:error name="mode" />
        @if ($onAgent->onCodex())
            <div class="rounded-lg bg-zinc-50 px-3 py-2 text-xs dark:bg-zinc-800">
                <div class="font-medium">{{ __('Tools') }}</div>
                <div class="mt-1 flex flex-wrap gap-1">
                    <flux:badge size="sm" icon="command-line">{{ __('shell') }}</flux:badge>
                    <flux:badge size="sm" icon="pencil-square">{{ __('file edits') }}</flux:badge>
                    @if ($browser)<flux:badge size="sm" icon="globe-alt" color="sky">{{ __('browser') }}</flux:badge>@endif
                    @foreach ($mcpNames as $name)<flux:badge size="sm" class="font-mono">{{ $name }}</flux:badge>@endforeach
                </div>
                <div class="mt-1 text-zinc-500">
                    {{ $onAgent === \App\Agents\Agent::Local
                        ? __('The same harness as Codex, pointed at this server\'s model: it reads and edits the repository, runs its commands and tests, follows AGENTS.md and the repository\'s skills, and uses the project\'s MCP servers. It cannot stop to ask: the mode above says how far it may go.')
                        : __('Codex reads and edits the repository, runs its commands and tests, follows AGENTS.md and the repository\'s skills, and uses the project\'s MCP servers. It cannot stop to ask: the mode above says how far it may go.') }}
                </div>
            </div>
        @endif
        @if ($onAgent === \App\Agents\Agent::Claude)
        <div class="rounded-lg bg-zinc-50 px-3 py-2 text-xs dark:bg-zinc-800">
            <div class="font-medium">{{ __('Runs without asking') }}</div>
            @if ($ownRules->isNotEmpty())
                <div class="mt-1 flex flex-wrap gap-1">
                    @foreach ($ownRules as $rule)
                        <flux:badge size="sm" class="font-mono" wire:key="rule-{{ $rule->uuid }}" :title="$rule->rule">
                            {{ \App\Claude\AllowRules::label($rule->rule) }}
                            <flux:badge.close wire:click="forgetRule('{{ $rule->uuid }}')" :aria-label="__('Ask again for :rule', ['rule' => \App\Claude\AllowRules::label($rule->rule)])" />
                        </flux:badge>
                    @endforeach
                </div>
            @endif
            <div class="mt-1 text-zinc-500">
                {{ $ownRules->isNotEmpty()
                    ? __('Yours on this project, from "Always allow"; × asks again from the next message. Plan only still changes nothing.')
                    : __('Nothing of yours yet: "Always allow" on a request adds it here. Plan only still changes nothing.') }}
            </div>
            @if ($roleRules !== [])
                <details class="mt-1.5">
                    <summary class="cursor-pointer text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200">{{ trans_choice('And :count everyday command of your role|And :count everyday commands of your role', count($roleRules), ['count' => count($roleRules)]) }}</summary>
                    <div class="mt-1 flex flex-wrap gap-1">
                        @foreach ($roleRules as $rule)<flux:badge size="sm" variant="pill" class="font-mono" :title="$rule">{{ \App\Claude\AllowRules::label($rule) }}</flux:badge>@endforeach
                    </div>
                </details>
            @endif
        </div>
        <div class="rounded-lg bg-zinc-50 px-3 py-2 text-xs dark:bg-zinc-800">
            <div class="font-medium">{{ __('MCP servers') }}</div>
            @if ($mcpNames !== [])
                <div class="mt-1 flex flex-wrap gap-1">
                    @foreach ($mcpNames as $name)<flux:badge size="sm" class="font-mono">{{ $name }}</flux:badge>@endforeach
                </div>
            @endif
            <div class="mt-1 text-zinc-500">{{ $mcpNames !== [] ? __('From the project settings, plus any in the repository\'s .mcp.json.') : __('None from the project settings; the repository\'s .mcp.json still applies.') }}</div>
        </div>
        <div class="rounded-lg bg-zinc-50 px-3 py-2 text-xs dark:bg-zinc-800">
            <div class="font-medium">{{ __('Studio tools') }}</div>
            <div class="mt-1 flex flex-wrap gap-1">
                @if ($browser)
                    <flux:badge size="sm" icon="globe-alt" color="sky">{{ __('browser') }}</flux:badge>
                    <flux:badge size="sm" icon="cpu-chip" class="font-mono">browser-qa</flux:badge>
                @endif
                <flux:badge size="sm" icon="cpu-chip" class="font-mono">code-reviewer</flux:badge>
                <flux:badge size="sm" icon="cpu-chip" class="font-mono">test-runner</flux:badge>
            </div>
            <div class="mt-1 text-zinc-500">
                {{ $browser
                    ? __('Claude opens the preview in a browser signed in as you, takes screenshots and reads the console; looking never asks, clicking asks unless edits are allowed. Subagents (code-reviewer, test-runner, browser-qa) run in parallel; the repository\'s .claude/agents apply too. Sandboxes and the browser are project settings under Agent.')
                    : __('The browser is off for this project (turn it on under Project → Agent). Subagents code-reviewer and test-runner still run; the repository\'s .claude/agents apply too.') }}
            </div>
        </div>
        @endif
        <div class="flex justify-end gap-2">
            <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
        </div>
    </form>
</flux:modal>
