@props(['conversation', 'canChat' => false])

@php
    $user = $conversation->user;
    $agent = $conversation->runsOn();
    $onCursor = $agent === \App\Agents\Agent::Cursor;
    $onCodex = $agent === \App\Agents\Agent::Codex;
    $onLocal = $agent === \App\Agents\Agent::Local;
    $onClaude = $agent === \App\Agents\Agent::Claude;
    // what the next message runs on: the project's Claude account, the person's Cursor subscription
    // or Codex account, or the server's own model
    $choice = \App\Accounts\Accounts::claude($user, $conversation->workspace->project);
    $cursor = $onCursor ? \App\Accounts\Accounts::cursor($user) : null;
    $codex = $onCodex ? \App\Accounts\Accounts::codex($user) : null;
    $local = $onLocal ? app(\App\Inference\Inference::class) : null;
    // one click to the server's own model, for whoever wants this conversation there
    $goLocal = $canChat && ! $onLocal && ! $conversation->isBusy() && app(\App\Inference\Inference::class)->ready();
    $claude = $choice?->account;
    $account = $claude?->isUsable() ? $claude->kind->value : null;
    $ran = $conversation->runtime['auth'] ?? null;
    $chosen = \App\Claude\ModelName::label($conversation->model);
    $actual = \App\Claude\ModelName::label($conversation->runtime['model'] ?? null);
    $effort = $conversation->effort;
    $mode = $conversation->permission_mode;
    $usage = $account === 'subscription' ? $claude->usage : null;
    $resets = filled($usage['resets_at'] ?? null) ? \Illuminate\Support\Carbon::parse($usage['resets_at'])->timezone(config('app.timezone')) : null;
    $cost = $conversation->last_result['total_cost_usd'] ?? null;
    // a cost only means something on an API key: on a subscription it is a list-price estimate of nothing you pay
    $showCost = $onClaude && $cost !== null && ($ran ?? $account) === 'api_key';
    $chip = 'inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 ring-1 ring-inset whitespace-nowrap';
    $plain = 'bg-zinc-50 text-zinc-600 ring-zinc-200 dark:bg-zinc-800/60 dark:text-zinc-300 dark:ring-zinc-700';
@endphp

<div {{ $attributes->class('flex flex-wrap items-center gap-1.5 text-[11px] leading-4') }}>
    {{-- Where the conversation is --}}
    <span @class([$chip, $plain])>
        <x-studio.conversation-dot :conversation="$conversation" class="size-1.5!" />
        {{ $conversation->status->label() }}
    </span>

    @if ($onCursor)
        <a href="{{ route('connections.edit', ['tab' => 'cursor']) }}" wire:navigate @class([
            $chip,
            'bg-sky-50 text-sky-800 ring-sky-200 dark:bg-sky-950/50 dark:text-sky-300 dark:ring-sky-800' => $cursor?->signed_in,
            'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/50 dark:text-red-300 dark:ring-red-800' => ! $cursor?->signed_in,
        ]) title="{{ $cursor?->signed_in ? __('Your Cursor subscription') : ($cursor ? __(':account is not signed in: check it in Settings → Accounts', ['account' => $cursor->name]) : __('Connect Cursor in Settings → Accounts')) }}">
            <flux:icon name="command-line" variant="micro" class="size-3" />
            {{ $cursor ? $cursor->name : __('No Cursor subscription') }}
        </a>
    @elseif ($onCodex)
        <a href="{{ route('connections.edit', ['tab' => 'codex']) }}" wire:navigate @class([
            $chip,
            'bg-amber-50 text-amber-800 ring-amber-300 dark:bg-amber-950/50 dark:text-amber-300 dark:ring-amber-800' => $codex?->isUsable() && $codex->kind === \App\Models\CodexAccount::API_KEY,
            'bg-emerald-50 text-emerald-800 ring-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:ring-emerald-800' => $codex?->isUsable() && $codex->kind === \App\Models\CodexAccount::SUBSCRIPTION,
            'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/50 dark:text-red-300 dark:ring-red-800' => ! $codex?->isUsable(),
        ]) title="{{ $codex?->isUsable() ? ($codex->kind === \App\Models\CodexAccount::API_KEY ? __('Billed by the token on your OpenAI account') : __('Your ChatGPT plan, within its limits')) : ($codex ? __(':account is not signed in: check it in Settings → Accounts', ['account' => $codex->name]) : __('Connect Codex in Settings → Accounts')) }}">
            <flux:icon :name="$codex?->isUsable() ? ($codex->kind === \App\Models\CodexAccount::API_KEY ? 'key' : 'command-line') : 'exclamation-triangle'" variant="micro" class="size-3" />
            {{ $codex ? $codex->name : __('No Codex account') }}
        </a>
    @elseif ($onLocal)
        <span @class([
            $chip,
            'bg-lime-50 text-lime-800 ring-lime-300 dark:bg-lime-950/50 dark:text-lime-300 dark:ring-lime-800' => $local->ready(),
            'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/50 dark:text-red-300 dark:ring-red-800' => ! $local->ready(),
        ]) title="{{ $local->ready() ? __('An open model on this server: no account, no bill, and nothing leaves the server') : __('Local inference is not available right now: an administrator finds why in Administration → Local inference') }}">
            <flux:icon :name="$local->ready() ? 'server' : 'exclamation-triangle'" variant="micro" class="size-3" />
            {{ $local->ready() ? __('On this server') : __('Local inference is off') }}
        </span>
    @else
    {{-- Which Claude: an API key is billed by the token, so it shows plainly --}}
    <a href="{{ route('connections.edit') }}" wire:navigate @class([
        $chip,
        'bg-amber-50 text-amber-800 ring-amber-300 dark:bg-amber-950/50 dark:text-amber-300 dark:ring-amber-800' => $account === 'api_key',
        'bg-violet-50 text-violet-800 ring-violet-200 dark:bg-violet-950/50 dark:text-violet-300 dark:ring-violet-800' => $account === 'subscription',
        'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/50 dark:text-red-300 dark:ring-red-800' => $account === null,
    ]) title="{{ ($account === 'api_key' ? __('Billed by the token on your Anthropic Console account') : ($account === 'subscription' ? __('Your Claude plan, within its limits') : ($claude ? __(':account is not signed in: check it in Settings → Accounts', ['account' => $claude->name]) : __('Connect Claude in Settings → Accounts')))).($choice ? ' · '.$choice->reason() : '') }}">
        <flux:icon :name="$account === 'api_key' ? 'key' : ($account === 'subscription' ? 'sparkles' : 'exclamation-triangle')" variant="micro" class="size-3" />
        {{ $claude ? $claude->name : __('No Claude account') }}
    </a>
    @endif

    {{-- within limits and no percentage yet: nothing worth a chip --}}
    @if ($onClaude && $account === 'subscription' && $usage && (isset($usage['percent']) || isset($usage['week_percent']) || in_array($usage['status'] ?? '', ['rejected', 'allowed_warning'], true)))
        @php
            // the five-hour window and the week, as /usage shows them; either may be unknown yet
            $percent = $usage['percent'] ?? null;
            $week = $usage['week_percent'] ?? null;
            $weekResets = filled($usage['week_resets_at'] ?? null) ? \Illuminate\Support\Carbon::parse($usage['week_resets_at'])->timezone(config('app.timezone')) : null;
            $when = fn ($at) => $at->isToday() ? $at->format('H:i') : $at->translatedFormat('D H:i');
            $worst = max($percent ?? 0, $week ?? 0);
            $tip = array_filter([
                $percent !== null ? __('Five-hour window: :percent% used', ['percent' => $percent]).($resets?->isFuture() ? ', '.__('resets :time', ['time' => $when($resets)]) : '') : null,
                $week !== null ? __('Week: :percent% used', ['percent' => $week]).($weekResets?->isFuture() ? ', '.__('resets :time', ['time' => $when($weekResets)]) : '') : null,
                __('What Claude Code last said about your plan, :when.', ['when' => \Illuminate\Support\Carbon::parse($usage['at'] ?? now())->diffForHumans()]),
            ]);
        @endphp
        <span @class([
            $chip,
            $plain => ($usage['status'] ?? '') !== 'rejected' && ($usage['status'] ?? '') !== 'allowed_warning' && $worst < 80,
            'bg-amber-50 text-amber-800 ring-amber-300 dark:bg-amber-950/50 dark:text-amber-300 dark:ring-amber-800' => ($usage['status'] ?? '') !== 'rejected' && (($usage['status'] ?? '') === 'allowed_warning' || $worst >= 80),
            'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/50 dark:text-red-300 dark:ring-red-800' => ($usage['status'] ?? '') === 'rejected',
        ]) title="{{ implode(' · ', $tip) }}">
            @if ($percent !== null || $week !== null)
                @php($shown = $percent ?? $week)
                <span class="h-1 w-10 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                    <span @class(['block h-full rounded-full', 'bg-violet-500' => $shown < 80, 'bg-amber-500' => $shown >= 80 && $shown < 100, 'bg-red-500' => $shown >= 100]) style="width: {{ $shown }}%"></span>
                </span>
                @if ($percent !== null)
                    {{ __('5h :percent%', ['percent' => $percent]) }}
                @endif
                @if ($week !== null)
                    @if ($percent !== null) · @endif
                    {{ __('week :percent%', ['percent' => $week]) }}
                @endif
            @elseif (($usage['status'] ?? '') === 'rejected')
                {{ __('limit reached') }}
            @else
                {{ __('near the limit') }}
            @endif
            @if ($resets && $resets->isFuture())
                · {{ __('resets :time', ['time' => $when($resets)]) }}
            @endif
        </span>
    @elseif ($showCost)
        <span @class([$chip, $plain]) title="{{ __('Estimated by Claude Code from its price list; your Console bills the exact amount.') }}">
            ≈ {{ number_format((float) $cost, 2) }} $ {{ __('last turn') }}
        </span>
    @endif

    {{-- How it runs: model, effort, mode — a click opens Model & mode --}}
    @php($settings = $canChat ? 'button' : 'span')
    <{{ $settings }} @if ($canChat) type="button" x-on:click="$flux.modal('chat-settings').show()" @endif @class([$chip, $plain, 'cursor-pointer hover:ring-zinc-400 dark:hover:ring-zinc-500' => $canChat]) title="{{ __('Model') }}">
        <flux:icon.cpu-chip variant="micro" class="size-3" />
        @if ($onCursor)
            Cursor
        @elseif ($onLocal)
            {{ $chosen ?? \App\Claude\ModelName::label($conversation->runtime['model'] ?? $local->defaultModel()) ?? __('Local model') }}
        @elseif ($chosen)
            {{ $chosen }}
        @else
            {{ __('Default') }}@if ($actual)<span class="text-zinc-400"> · {{ $actual }}</span>@endif
        @endif
    </{{ $settings }}>
    @unless ($onCursor)
    <{{ $settings }} @if ($canChat) type="button" x-on:click="$flux.modal('chat-settings').show()" @endif @class([$chip, $plain, 'cursor-pointer hover:ring-zinc-400 dark:hover:ring-zinc-500' => $canChat]) title="{{ __('Effort') }}">
        <flux:icon.light-bulb variant="micro" class="size-3" />
        {{ __('effort :level', ['level' => mb_strtolower(__((string) (config('studio.efforts')[(string) $effort] ?? $effort ?: 'Default')))]) }}
    </{{ $settings }}>
    @endunless
    <{{ $settings }} @if ($canChat) type="button" x-on:click="$flux.modal('chat-settings').show()" @endif @class([
        $chip,
        'cursor-pointer hover:ring-zinc-400 dark:hover:ring-zinc-500' => $canChat,
        $plain => ! in_array($mode, ['auto', 'plan'], true),
        'bg-orange-50 text-orange-800 ring-orange-300 dark:bg-orange-950/50 dark:text-orange-300 dark:ring-orange-800' => $mode === 'auto',
        'bg-sky-50 text-sky-800 ring-sky-200 dark:bg-sky-950/50 dark:text-sky-300 dark:ring-sky-800' => $mode === 'plan',
    ]) title="{{ __('Mode') }}">
        <flux:icon :name="match ($mode) { 'auto' => 'rocket-launch', 'plan' => 'map', 'acceptEdits' => 'pencil-square', default => 'hand-raised' }" variant="micro" class="size-3" />
        {{ $conversation->modeLabel() }}
    </{{ $settings }}>
    {{-- Go local: this conversation on the server's own model, in one click, whatever else is connected --}}
    @if ($goLocal)
        <button type="button" wire:click="continueOnLocal"
            wire:confirm="{{ __('Continue this conversation on the local model? It runs on this server, with no account, and nothing leaves it. The agent starts fresh there: the messages stay, say where you were.') }}"
            @class([$chip, 'cursor-pointer bg-lime-50 text-lime-800 ring-lime-300 hover:ring-lime-500 dark:bg-lime-950/50 dark:text-lime-300 dark:ring-lime-800'])
            title="{{ __('Continue this conversation on this server\'s own model: no account, nothing leaves the server') }}">
            <flux:icon name="cpu-chip" variant="micro" class="size-3" />
            {{ __('Go local') }}
        </button>
    @endif
</div>
