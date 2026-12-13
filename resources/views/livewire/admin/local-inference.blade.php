{{-- Administration → Local inference. While an install or a download runs, the page asks again every few seconds. --}}
<div class="flex h-full w-full flex-1 flex-col gap-8" @if ($running) wire:poll.3s @endif>
    <div>
        <flux:heading size="xl">{{ __('Local inference') }}</flux:heading>
        @if ($remote)
            <flux:text class="mt-1">{{ __('Open models on a model server of yours, so that Studio needs no account with a provider: conversations with the Local model agent, commit messages and the editor\'s code completion. What they read of a project goes to that server and nowhere else.') }}</flux:text>
        @else
            <flux:text class="mt-1">{{ __('Open models that run on this server, so that Studio needs no account anywhere: conversations with the Local model agent, commit messages and the editor\'s code completion. Nothing of a project leaves the server.') }}</flux:text>
        @endif
    </div>

    @if ($error)
        <flux:callout variant="danger" icon="exclamation-triangle">
            <flux:callout.text>{{ $error }}</flux:callout.text>
        </flux:callout>
    @endif

    {{-- The runtime --}}
    <section id="runtime" class="scroll-mt-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="lg">{{ __('Runtime') }}</flux:heading>
            <div class="flex flex-wrap gap-2">
                @if ($managed && ! $installed)
                    <flux:button size="sm" variant="primary" icon="arrow-down-tray" wire:click="install" :disabled="$running"
                        wire:confirm="{{ $recommended
                            ? __('Install Ollama on this server and download :model (:size GB)? It runs as a service of its own, on the loopback only. A few minutes, more for the download.', ['model' => $recommended['name'], 'size' => $recommended['download_gb']]).($recommendedCompletion ? ' '.__('The editor\'s completion model (:model, :size GB) comes with it.', ['model' => $recommendedCompletion['name'], 'size' => $recommendedCompletion['download_gb']]) : '')
                            : __('Install Ollama on this server? It runs as a service of its own, on the loopback only. You then choose a model below.') }}">
                        {{ $recommended ? __('Install with :model', ['model' => $recommended['name']]) : __('Install') }}
                    </flux:button>
                @endif
                @if ($managed && $installed)
                    <flux:dropdown align="end">
                        <flux:button size="sm" icon="trash" :disabled="$running">{{ __('Uninstall') }}</flux:button>
                        <flux:menu>
                            <flux:menu.item wire:click="uninstall(false)"
                                wire:confirm="{{ __('Remove Ollama from this server and keep its models on disk? Conversations on the Local model stay, to read or to switch to another agent.') }}">
                                {{ __('Remove Ollama, keep the models') }}
                            </flux:menu.item>
                            <flux:menu.item variant="danger" wire:click="uninstall(true)"
                                wire:confirm="{{ __('Remove Ollama and every model it downloaded from this server? This frees the disk; the models have to be downloaded again.') }}">
                                {{ __('Remove Ollama and its models') }}
                            </flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                @endif
            </div>
        </div>

        @if ($remote)
            {{-- A model server elsewhere: what Studio is connected to, and the way back --}}
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0 flex-1">
                        <flux:text class="text-xs uppercase tracking-wide">{{ __('Model server elsewhere') }}</flux:text>
                        <div class="mt-1 flex flex-wrap items-center gap-2">
                            <span class="truncate font-mono text-sm">{{ $remote['url'] }}</span>
                            @if ($reachable)
                                <flux:badge size="sm" color="green">{{ __('answering') }}</flux:badge>
                                <flux:badge size="sm" color="zinc">{{ $api === 'ollama' ? __('Ollama :version', ['version' => $version]) : __('OpenAI-compatible API') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="amber">{{ __('not answering') }}</flux:badge>
                            @endif
                            <flux:badge size="sm" color="zinc">{{ $remote['token'] ? __('with a token') : __('no token') }}</flux:badge>
                        </div>
                        <flux:text class="mt-2 text-xs">
                            {{ __('Conversations of the Local model agent, commit messages and the editor\'s completion are asked of that server: what a conversation reads of a project travels to it, and nowhere else. Its models are added and removed there.') }}
                            @if ($api === 'openai') {{ __('An OpenAI-compatible server runs conversations and commit messages; the editor\'s code completion needs Ollama\'s API.') }} @endif
                            @if (! $reachable) {{ __('Nothing answers there now, or it refuses the token: conversations on the Local model fail until it does. Disconnect and connect again to change the address or the token.') }} @endif
                            @if (str_starts_with($remote['url'], 'http://') && $remote['token']) {{ __('The address is plain http: the token and the code travel unencrypted, which is fine on a private network or a tunnel and nowhere else.') }} @endif
                        </flux:text>
                    </div>
                    <flux:button size="sm" icon="x-mark" class="shrink-0" wire:click="disconnectRemote"
                        wire:confirm="{{ __('Disconnect from :url? Its address and token are forgotten, and Studio goes back to this server\'s own runtime. Conversations on the Local model stay, to read or to switch.', ['url' => $remote['url']]) }}">
                        {{ __('Disconnect') }}
                    </flux:button>
                </div>
            </div>
        @endif

        @unless ($managed || $remote)
            <flux:callout icon="information-circle" variant="secondary">
                <flux:callout.text>{{ __('This Studio is a local installation: it uses the Ollama that answers at :url. Install it on this computer and download models with "ollama pull"; they show up here.', ['url' => $url]) }}</flux:callout.text>
            </flux:callout>
        @endunless

        @unless ($remote)
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="text-xs uppercase tracking-wide">{{ __('Ollama') }}</flux:text>
                <div class="mt-1 flex items-center gap-2">
                    @if ($reachable)
                        <span class="font-mono text-lg">{{ $version }}</span>
                        <flux:badge size="sm" color="green">{{ __('running') }}</flux:badge>
                    @elseif ($installed)
                        <flux:badge size="sm" color="amber">{{ __('installed, not answering') }}</flux:badge>
                    @else
                        <flux:badge size="sm" color="zinc">{{ __('not installed') }}</flux:badge>
                    @endif
                </div>
                <flux:text class="mt-1 text-xs">{{ __('At :url: no port is open to the outside.', ['url' => $url]) }}</flux:text>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700 sm:col-span-2">
                <flux:text class="text-xs uppercase tracking-wide">{{ __('This server') }}</flux:text>
                <div class="mt-1 text-sm">{{ $hardware->summary() }}</div>
                @if ($hardware->cpu)
                    <flux:text class="mt-1 text-xs">{{ $hardware->cpu }}@if ($hardware->diskFreeMb !== null) · {{ __(':gb GB free for models', ['gb' => (int) floor($hardware->diskFreeMb / 1024)]) }}@endif</flux:text>
                @endif
                @if ($hardware->known() && ! $hardware->hasGpu())
                    <flux:text class="mt-1 text-xs">{{ __('Without a GPU a model answers at the pace of the processor, and an agent asks a lot of it: before a message it reads thousands of words of instructions and tools, so the first answer of a conversation takes minutes, and the ones after it are still slow. Good for the editor\'s completion, for commit messages and for the day nothing else answers; for daily work, give the models a GPU, here or on a server elsewhere.') }}</flux:text>
                @endif
            </div>
        </div>

        {{-- Or a model server elsewhere: an address and, when it asks for one, a token --}}
        @unless ($running)
            <form wire:submit="connectRemote" class="rounded-xl border border-dashed border-zinc-300 p-4 dark:border-zinc-600">
                <flux:heading size="sm">{{ __('Or use a model server elsewhere') }}</flux:heading>
                <flux:text class="mt-1 text-xs">{{ __('A GPU machine in the office, a rented one, any server that speaks Ollama\'s API or an OpenAI-compatible one: Studio asks it instead of running the models here. Give its address (an IP or a name, with its port) and the token it asks for, if it asks for one. Studio tries it before keeping anything, and keeps the token encrypted.') }}</flux:text>
                <div class="mt-3 flex flex-wrap items-end gap-2">
                    <div class="min-w-64 flex-1">
                        <flux:input wire:model="remote_url" size="sm" :label="__('Address')" placeholder="https://gpu.example.com:11434" autocomplete="off" />
                    </div>
                    <div class="min-w-56 flex-1">
                        <flux:input wire:model="remote_token" size="sm" type="password" :label="__('Token (optional)')" placeholder="{{ __('sent as Authorization: Bearer') }}" autocomplete="new-password" />
                    </div>
                    <flux:button type="submit" size="sm" icon="link">{{ __('Connect') }}</flux:button>
                </div>
                @if ($server && $installed)
                    <flux:text class="mt-2 text-xs">{{ __('Ollama stays installed on this server and is left alone while Studio is connected elsewhere.') }}</flux:text>
                @endif
            </form>
        @endunless
        @endunless

        @if ($task && $task['status'] === 'running')
            <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 dark:border-blue-900 dark:bg-blue-950/40">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-sm font-medium">
                            {{ $task['kind'] === 'install' ? __('Installing Ollama') : __('Downloading :model', ['model' => $task['model']]) }}
                            @if ($task['percent'] !== null) · {{ $task['percent'] }}% @endif
                        </div>
                        @if ($task['detail'])
                            <flux:text class="truncate text-xs">{{ $task['detail'] }}</flux:text>
                        @endif
                    </div>
                    <flux:button size="xs" icon="x-mark" wire:click="cancel" wire:confirm="{{ __('Stop it? What was downloaded stays: the next download goes on from there.') }}">{{ __('Stop') }}</flux:button>
                </div>
                <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-blue-100 dark:bg-blue-900">
                    <div class="h-full rounded-full bg-blue-500 transition-all" style="width: {{ $task['percent'] ?? 3 }}%"></div>
                </div>
            </div>
        @elseif ($task && $task['status'] === 'failed')
            <flux:callout variant="danger" icon="exclamation-triangle">
                <flux:callout.text>
                    {{ $task['kind'] === 'install' ? __('Ollama could not be installed: :error', ['error' => $task['error'] ?? '']) : __(':model could not be downloaded: :error', ['model' => $task['model'], 'error' => $task['error'] ?? '']) }}
                </flux:callout.text>
            </flux:callout>
        @endif

        @if ($installed)
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:switch wire:model.live="enabled" :label="__('People can run conversations on the local models')" />
                <flux:text class="mt-2 text-xs">
                    @if ($ready)
                        {{ __('On: everyone finds Local model among the agents, with no account to connect. A conversation that another agent could not answer offers to go on here.') }}
                    @elseif ($enabled)
                        {{ __('On, but no model that can use tools is installed yet: download one below.') }}
                    @else
                        {{ __('Off: the models stay on the server, nobody is offered them.') }}
                    @endif
                </flux:text>
                @if ($enabled)
                    <div class="mt-4 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                        <flux:switch wire:model.live="first" :label="__('New conversations start on the local model')" />
                        <flux:text class="mt-2 text-xs">
                            {{ $first
                                ? __('On: Studio works on its own model first. Everyone who has not chosen an agent in Settings → Accounts starts there, with or without an account of their own; a provider is a choice in Model & mode, or in the New menu.')
                                : __('Off: a conversation starts on the person\'s own agent, and on the local model only for who has no account, or chose it in Settings → Accounts. Either way it is one click away in the New menu and in the chat.') }}
                        </flux:text>
                    </div>
                @endif
            </div>
        @endif
    </section>

    {{-- The installed models --}}
    @if ($installed)
        <section id="installed" class="scroll-mt-6 space-y-4">
            <flux:heading size="lg">{{ $remote ? __('Models on that server') : __('Installed models') }}</flux:heading>
            @if ($models === [])
                <flux:text>{{ $remote ? __('None yet: add one on that server, and it shows up here.') : __('None yet. Choose one from the list below: the one marked "Suggested" is the most capable this server runs well.') }}</flux:text>
            @else
                <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                    <table class="w-full text-sm">
                        <tbody>
                            @foreach ($models as $model)
                                <tr wire:key="installed-{{ $model['name'] }}" class="border-b border-zinc-200 last:border-b-0 dark:border-zinc-700">
                                    <td class="px-4 py-3">
                                        <span class="font-mono">{{ $model['name'] }}</span>
                                        @if ($model['name'] === $default)
                                            <flux:badge size="sm" color="green" class="ml-1">{{ __('default') }}</flux:badge>
                                        @endif
                                        @if ($model['name'] === $completion_model)
                                            <flux:badge size="sm" color="blue" class="ml-1">{{ __('editor') }}</flux:badge>
                                        @endif
                                        @unless ($model['tools'] || $model['insert'])
                                            <flux:badge size="sm" color="amber" class="ml-1">{{ __('no tools: not for conversations') }}</flux:badge>
                                        @endunless
                                        @if ($model['tools'] && \App\Inference\Inference::editorOnly($model))
                                            <flux:badge size="sm" color="zinc" class="ml-1">{{ __('for the editor: too small for conversations') }}</flux:badge>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-zinc-500">
                                        {{ implode(' · ', array_filter([$model['parameters'], $model['quantization'], $model['size'] > 0 ? Number::fileSize($model['size'], 1) : null, $model['context'] ? \App\Inference\ModelCatalog::contextLabel($model['context']).' '.__('context') : null])) }}
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        @if ($model['tools'] && $model['name'] !== $default && ! \App\Inference\Inference::editorOnly($model))
                                            <flux:button size="xs" wire:click="makeDefault('{{ $model['name'] }}')">{{ __('Make default') }}</flux:button>
                                        @endif
                                        @unless ($remote)
                                            <flux:button size="xs" icon="trash" wire:click="remove('{{ $model['name'] }}')" :disabled="$running"
                                                wire:confirm="{{ __('Remove :model from the server? Conversations on it go on with the default model.', ['model' => $model['name']]) }}" />
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    {{-- The catalogue: what this server could run. Elsewhere, the models are that server's business. --}}
    @unless ($remote)
    <section id="models" class="scroll-mt-6 space-y-4">
        <div>
            <flux:heading size="lg">{{ __('Models for coding') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Open-weight models from known labs that call tools reliably, which is what an agent is made of. From a small VPS up to a GPU server: each row says what it takes, and how it would run here.') }}</flux:text>
        </div>

        @foreach ($tiers as $key => $tier)
            @continue(! $catalog->has($key))
            <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                <div class="border-b border-zinc-200 bg-zinc-50 px-4 py-2 dark:border-zinc-700 dark:bg-zinc-800/50">
                    <span class="text-sm font-medium">{{ __($tier['label']) }}</span>
                    <span class="ml-2 text-xs text-zinc-500">{{ __($tier['hardware']) }}</span>
                </div>
                @foreach ($catalog[$key] as $model)
                    <div wire:key="catalog-{{ $model['id'] }}" class="flex flex-wrap items-start justify-between gap-3 border-b border-zinc-200 px-4 py-3 last:border-b-0 dark:border-zinc-700">
                        <div class="min-w-0 flex-1 basis-80">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-medium">{{ $model['name'] }}</span>
                                <span class="font-mono text-xs text-zinc-500">{{ $model['id'] }}</span>
                                @if ($model['recommended'])
                                    <flux:badge size="sm" color="green">{{ __('Suggested for this server') }}</flux:badge>
                                @endif
                                @if ($model['fit'] !== \App\Inference\ModelCatalog::UNKNOWN)
                                    <flux:badge size="sm" :color="match ($model['fit']) { 'gpu', 'cpu' => 'blue', 'split', 'slow' => 'amber', default => 'zinc' }">{{ \App\Inference\ModelCatalog::fitLabel($model['fit']) }}</flux:badge>
                                @endif
                            </div>
                            <flux:text class="mt-1 text-xs">{{ __($model['for']) }}</flux:text>
                            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-zinc-500">
                                <span>{{ $model['by'] }}@if ($model['license']) · {{ $model['license'] }}@endif</span>
                                <span>{{ __('GPU: :gb GB VRAM', ['gb' => $model['vram_gb']]) }}</span>
                                <span>{{ __('CPU only: :gb GB RAM', ['gb' => $model['ram_gb']]) }} · {{ match ($model['cpu']) { 'good' => __('works, slowly'), 'slow' => __('very slow'), default => __('not for it') } }}</span>
                                <span>{{ __('Download: :gb GB', ['gb' => $model['download_gb']]) }}</span>
                                <span>{{ \App\Inference\ModelCatalog::contextLabel($model['context']) }} {{ __('context') }}</span>
                            </div>
                        </div>
                        <div class="shrink-0">
                            @if ($model['installed'])
                                <flux:badge size="sm" color="zinc">{{ __('installed') }}</flux:badge>
                            @elseif ($task && $task['status'] === 'running' && $task['model'] === $model['id'])
                                <flux:badge size="sm" color="blue">{{ $task['percent'] !== null ? $task['percent'].'%' : __('downloading…') }}</flux:badge>
                            @elseif (! $installed)
                                <flux:button size="xs" icon="arrow-down-tray" wire:click="install('{{ $model['id'] }}')" :disabled="! $managed || $running || $model['no_room']"
                                    wire:confirm="{{ __('Install Ollama on this server and download :model (:size GB)?', ['model' => $model['name'], 'size' => $model['download_gb']]) }}">
                                    {{ __('Install with this') }}
                                </flux:button>
                            @else
                                <flux:button size="xs" icon="arrow-down-tray" wire:click="download('{{ $model['id'] }}')" :disabled="! $managed || $running || $model['no_room']"
                                    wire:confirm="{{ $model['fit'] === \App\Inference\ModelCatalog::NO
                                        ? __(':model is not for this server: it would not fit in memory, or answer too slowly to work with. Download it (:size GB) anyway?', ['model' => $model['name'], 'size' => $model['download_gb']])
                                        : __('Download :model (:size GB)?', ['model' => $model['name'], 'size' => $model['download_gb']]) }}">
                                    {{ __('Download') }}
                                </flux:button>
                            @endif
                            @if ($model['no_room'])
                                <flux:text class="mt-1 text-xs">{{ __('not enough free disk') }}</flux:text>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach

        @if ($managed && $installed)
            <form wire:submit="download" class="flex flex-wrap items-end gap-2">
                <div class="min-w-64 flex-1">
                    <flux:input wire:model="custom_model" size="sm" :label="__('Another model of the Ollama library')" placeholder="qwen3-coder:30b" />
                </div>
                <flux:button type="submit" size="sm" icon="arrow-down-tray" :disabled="$running">{{ __('Download') }}</flux:button>
            </form>
            <flux:text class="text-xs">{{ __('Any tag of ollama.com/library works. A conversation needs a model that can use tools; the page says when one cannot.') }}</flux:text>
        @endif
    </section>
    @endunless

    {{-- Code completion --}}
    <section id="completion" class="scroll-mt-6 space-y-4">
        <div>
            <flux:heading size="lg">{{ __('Code completion in the editor') }}</flux:heading>
            <flux:text class="mt-1">{{ __('The grey text that suggests the rest of a line while one types in the Files tab: Tab takes it, Esc leaves it. A small model of its own answers it, next to the conversations\' one, so that it comes back at once.') }}</flux:text>
        </div>

        <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
            @foreach ($completions as $model)
                <div wire:key="completion-{{ $model['id'] }}" class="flex flex-wrap items-start justify-between gap-3 border-b border-zinc-200 px-4 py-3 last:border-b-0 dark:border-zinc-700">
                    <div class="min-w-0 flex-1 basis-80">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-medium">{{ $model['name'] }}</span>
                            <span class="font-mono text-xs text-zinc-500">{{ $model['id'] }}</span>
                        </div>
                        <flux:text class="mt-1 text-xs">{{ __($model['for']) }}</flux:text>
                        <div class="mt-1 flex flex-wrap gap-x-4 text-xs text-zinc-500">
                            <span>{{ $model['by'] }} · {{ $model['license'] }}</span>
                            <span>{{ __(':gb GB RAM or VRAM', ['gb' => $model['ram_gb']]) }}</span>
                            <span>{{ __('Download: :gb GB', ['gb' => $model['download_gb']]) }}</span>
                        </div>
                    </div>
                    <div class="shrink-0">
                        @if ($model['installed'])
                            <flux:badge size="sm" color="zinc">{{ __('installed') }}</flux:badge>
                        @elseif ($task && $task['status'] === 'running' && $task['model'] === $model['id'])
                            <flux:badge size="sm" color="blue">{{ $task['percent'] !== null ? $task['percent'].'%' : __('downloading…') }}</flux:badge>
                        @else
                            <flux:button size="xs" icon="arrow-down-tray" wire:click="download('{{ $model['id'] }}')" :disabled="! $managed || ! $installed || $running"
                                wire:confirm="{{ __('Download :model (:size GB) for the editor\'s code completion?', ['model' => $model['name'], 'size' => $model['download_gb']]) }}">
                                {{ __('Download') }}
                            </flux:button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        @if ($completionModels !== [])
            <div class="max-w-md">
                <flux:select wire:model.live="completion_model" size="sm" :label="__('The editor completes code with')">
                    <flux:select.option value="">{{ __('Nothing: completion off') }}</flux:select.option>
                    @foreach ($completionModels as $name)
                        <flux:select.option value="{{ $name }}">{{ $name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        @endif
    </section>

    {{-- The service's settings --}}
    <section id="settings" class="scroll-mt-6 space-y-4">
        <div>
            <flux:heading size="lg">{{ __('Memory and speed') }}</flux:heading>
            <flux:text class="mt-1">{{ __('How the service loads its models. The context is what a model can keep in mind at once: an agent fills it with its instructions, the files it reads and the commands it runs.') }}</flux:text>
        </div>

        <form wire:submit="saveSettings" class="grid max-w-3xl gap-4 sm:grid-cols-2">
            <flux:select wire:model="context_length" size="sm" :label="__('Context')">
                @foreach ($contextLengths as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="keep_alive" size="sm" :label="__('A model stays in memory for')">
                @foreach ($keepAlives as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="parallel" size="sm" :label="__('Conversations answered at once')">
                @foreach ([1, 2, 3, 4, 6, 8] as $count)
                    <flux:select.option value="{{ $count }}">{{ $count === 1 ? __('1 — the others wait their turn') : __(':count — each takes its own context\'s memory', ['count' => $count]) }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="flex items-end pb-1">
                <flux:switch wire:model="compact_cache" :label="__('Compact context (about half its memory)')" />
            </div>
            <div class="sm:col-span-2">
                <flux:button type="submit" size="sm" variant="primary" :disabled="$running">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </section>

    <flux:callout icon="shield-check" variant="secondary">
        <flux:callout.heading>{{ __('Where the data goes') }}</flux:callout.heading>
        <flux:callout.text>{{ __('Nowhere. The models are files on this server and answer on its loopback: prompts, code and answers never reach a provider, and there is no key or subscription to keep. The agent works inside its conversation\'s folder, as far as its mode lets it. The runtime has no password of its own, as it listens on the loopback alone: whoever can run commands on this server can reach it.') }}</flux:callout.text>
    </flux:callout>
</div>
