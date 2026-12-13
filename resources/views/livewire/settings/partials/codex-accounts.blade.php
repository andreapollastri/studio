{{-- Codex accounts: a ChatGPT plan signed in with OpenAI's own CLI, in the person's home or, in development, on this computer; or an OpenAI API key. --}}
@php($onServer = \App\Codex\CodexLogin::onServer())
<div class="space-y-4" x-data="codexLogin" @if ($codexAccounts->where('kind', \App\Models\CodexAccount::SUBSCRIPTION)->isNotEmpty()) wire:init="refreshCodexSubscriptions" @endif>
    <div class="flex flex-wrap items-center gap-3">
        <flux:heading size="lg">Codex</flux:heading>
        <flux:badge size="sm" :color="$user->hasCodex() ? 'green' : 'yellow'">{{ trans_choice(':count account|:count accounts', $codexAccounts->count()) }}</flux:badge>
    </div>
    <flux:text>
        {{ $onServer
            ? __('OpenAI\'s Codex, on your own account: a ChatGPT plan, signed in with Codex\'s own login in a folder of your home on this server, or an OpenAI API key, kept encrypted. Studio never sees or keeps a plan\'s sign-in, and the use is billed to the account. An account is never shared with a colleague. A conversation runs on Codex when you choose it.')
            : __('OpenAI\'s Codex, on your own account: a ChatGPT plan, signed in with Codex\'s own login in a terminal on this computer, or an OpenAI API key, kept encrypted. Studio never sees or keeps a plan\'s sign-in, and the use is billed to the account.') }}
    </flux:text>

    @if ($codexAccounts->isNotEmpty())
        <div class="divide-y divide-zinc-100 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
            @foreach ($codexAccounts as $account)
                <div class="px-4 py-3" wire:key="codex-{{ $account->uuid }}">
                    @if ($editing_codex === $account->uuid)
                        <form wire:submit="saveCodex" class="flex flex-col gap-3">
                            <flux:input wire:model="edit_codex_name" :label="__('Name')" />
                            @unless ($account->isSubscription())
                                <flux:input wire:model="edit_codex_token" type="password" autocomplete="off" :label="__('New API key')" :description="__('Leave it empty to keep the one saved.')" placeholder="sk-…" />
                            @endunless
                            <div class="flex gap-2">
                                <flux:button type="submit" size="sm" variant="primary">{{ __('Save') }}</flux:button>
                                <flux:button size="sm" variant="ghost" wire:click="cancelCodex">{{ __('Cancel') }}</flux:button>
                            </div>
                        </form>
                    @else
                        <div class="flex flex-wrap items-center gap-3">
                            <flux:icon :name="$account->isSubscription() ? 'code-bracket' : 'key'" @class(['size-5 shrink-0', 'text-emerald-500' => $account->isSubscription(), 'text-amber-500' => ! $account->isSubscription()]) />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium">{{ $account->name }}</span>
                                    @if ($account->isSubscription())
                                        <flux:badge size="sm" color="emerald">{{ __('subscription') }}</flux:badge>
                                        <flux:badge size="sm" :color="$account->signed_in ? 'green' : 'yellow'">{{ $account->signed_in ? __('signed in') : __('not signed in') }}</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="amber">{{ __('API key') }}</flux:badge>
                                    @endif
                                </div>
                                @if ($account->isSubscription() && $account->checked_at)
                                    <div class="text-xs text-zinc-500">{{ __('checked :when', ['when' => $account->checked_at->diffForHumans()]) }}</div>
                                @elseif (! $account->isSubscription())
                                    <div class="text-xs text-zinc-500">{{ __('Billed by the token on your OpenAI account.') }}</div>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-1">
                                @if ($account->isSubscription())
                                    <flux:button size="sm" :variant="$account->signed_in ? 'ghost' : 'primary'" icon="command-line" x-on:click="start({{ Js::from($account->uuid) }}); $flux.modal('codex-login').show()">{{ $account->signed_in ? __('Sign in again') : __('Sign in to Codex') }}</flux:button>
                                    <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="refreshCodex({{ Js::from($account->uuid) }})" :aria-label="__('Check')" />
                                @endif
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions')" />
                                    <flux:menu>
                                        <flux:menu.item icon="pencil" wire:click="editCodex({{ Js::from($account->uuid) }})">{{ $account->isSubscription() ? __('Rename') : __('Edit') }}</flux:menu.item>
                                        @if ($account->isSubscription() && $account->signed_in)
                                            <flux:menu.item icon="arrow-right-start-on-rectangle" wire:click="logoutCodex({{ Js::from($account->uuid) }})" wire:confirm="{{ __('Sign out of :account on this server?', ['account' => $account->name]) }}">{{ __('Sign out') }}</flux:menu.item>
                                        @endif
                                        <flux:menu.separator />
                                        <flux:menu.item icon="trash" variant="danger" wire:click="removeCodex({{ Js::from($account->uuid) }})" wire:confirm="{{ $account->isSubscription() ? __('Remove :account? Its sign-in on this server goes with it.', ['account' => $account->name]) : __('Remove :account? Its key is deleted from Studio.', ['account' => $account->name]) }}">{{ __('Remove') }}</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <form class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700"
        x-on:submit.prevent="$wire.addCodex().then((uuid) => { if (uuid) { start(uuid); $flux.modal('codex-login').show() } })">
        <flux:heading size="sm">{{ __('Add a Codex account') }}</flux:heading>
        <flux:radio.group wire:model.live="new_codex_kind" variant="segmented">
            <flux:radio value="subscription" :label="__('ChatGPT plan')" icon="code-bracket" />
            <flux:radio value="api_key" :label="__('API key')" icon="key" />
        </flux:radio.group>
        <flux:input wire:model="new_codex_name" :label="__('Name')" :placeholder="$new_codex_kind === 'subscription' ? __('Personal Plus, Company Business…') : __('Company key, Client X…')" />
        @if ($new_codex_kind === 'api_key')
            <flux:input wire:model="new_codex_token" type="password" autocomplete="off" :label="__('OpenAI API key')" placeholder="sk-…" />
            <flux:text class="text-xs">{{ __('From platform.openai.com → API keys. Studio keeps it encrypted and hands it to Codex for your turns alone; the use is billed by the token on that account.') }}</flux:text>
        @else
            <flux:text class="text-xs">
                {{ __('Codex\'s own sign-in runs in a folder of its own for this plan: Studio never sees or keeps it. Your own plan, used by you alone, within its limits. It signs in with a device code, which your ChatGPT account must allow: Settings → Security → "Enable device code login" there (a workspace administrator may have to allow it).') }}
                @unless ($onServer){{ __('On this computer the terminal below is where codex login runs.') }}@endunless
            </flux:text>
        @endif
        <flux:button type="submit" variant="primary" :icon="$new_codex_kind === 'subscription' ? 'command-line' : 'plus'">{{ $new_codex_kind === 'subscription' ? __('Add and sign in') : __('Save the key') }}</flux:button>
    </form>

    <flux:modal name="codex-login" class="md:w-[48rem]" x-on:close="stop()">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Sign in to Codex') }}</flux:heading>
                <flux:text class="mt-1">{{ $onServer
                    ? __('This is Codex\'s own login, in a terminal in your home on the server. Studio shows the terminal and takes no part in the sign-in: it goes to OpenAI, never through Studio.')
                    : __('This is Codex\'s own login, in a terminal on this computer, in that plan\'s folder. Studio shows the terminal and takes no part in the sign-in: it goes to OpenAI, never through Studio.') }}</flux:text>
            </div>
            <ol class="list-decimal space-y-1 ps-5 text-sm text-zinc-600 dark:text-zinc-300">
                <li>{{ __('Open the sign-in page the terminal prints, and sign in with the ChatGPT account of this plan.') }}</li>
                <li>{{ __('Type there the one-time code the terminal shows. Only a code you asked for here: never one someone sent you.') }}</li>
                <li>{{ __('Come back here. The terminal finishes on its own when OpenAI has accepted the sign-in. Nothing is pasted into Studio.') }}</li>
            </ol>

            <div class="flex flex-wrap items-center gap-2">
                <template x-if="link">
                    <flux:button variant="primary" icon="arrow-top-right-on-square" x-on:click="window.open(link, '_blank', 'noopener'); focusTerminal()">{{ __('Open the sign-in page') }}</flux:button>
                </template>
                <template x-if="code">
                    <button type="button" class="inline-flex items-center gap-2 rounded-lg border border-zinc-200 px-3 py-1.5 font-mono text-sm tracking-widest hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800" x-on:click="copyCode()" title="{{ __('Copy the code') }}">
                        <span x-text="code"></span>
                        <span class="font-sans text-xs tracking-normal text-zinc-500" x-text="copied ? @js(__('copied')) : @js(__('copy'))"></span>
                    </button>
                </template>
                <flux:text class="text-xs" x-show="state === 'running' && ! link">{{ __('The page and the code appear here when Codex prints them in the terminal.') }}</flux:text>
            </div>

            <div wire:ignore id="codex-login-terminal" class="h-72 overflow-hidden rounded-lg bg-zinc-950 p-2" x-on:click="focusTerminal()"></div>

            <div class="flex items-center justify-between gap-3 text-sm">
                <span x-show="state === 'connecting'" class="flex items-center gap-2 text-zinc-500"><flux:icon.loading class="size-4" /><span x-text="{ ticket: @js(__('Preparing the sign-in…')), terminal: @js(__('Opening the terminal…')), socket: @js(__('Connecting to the server…')), codex: @js(__('Starting Codex…')) }[step] ?? @js(__('Starting Codex…'))"></span></span>
                <span x-show="state === 'done'" class="flex items-center gap-2 text-green-600"><flux:icon.check-circle class="size-4" />{{ __('Done: you are signed in.') }}</span>
                <span x-show="state === 'error'" class="text-red-600" x-text="error"></span>
                <span x-show="state === 'running'" class="text-xs text-zinc-500">{{ __('The terminal is live: Codex is waiting for you to finish in the browser.') }}</span>
                <div class="ms-auto flex gap-2">
                    <flux:button size="sm" variant="ghost" x-show="state === 'error'" x-on:click="start()">{{ __('Try again') }}</flux:button>
                    <flux:modal.close><flux:button size="sm" variant="primary">{{ __('Close') }}</flux:button></flux:modal.close>
                </div>
            </div>
        </div>
    </flux:modal>
</div>
