<?php

use App\Audit\Audit;
use App\Auth\EmailCodes;
use App\Concerns\PasswordValidationRules;
use App\Models\SsoIdentity;
use App\Models\SsoProvider;
use App\Server\SecurityPolicy;
use App\Support\SecurityLog;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Title;
use Livewire\Component;
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

new #[Title('Security settings')] class extends Component {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    public bool $canManageTwoFactor;

    public bool $twoFactorEnabled;

    public bool $requiresConfirmation;

    /** The installation requires two-factor of this account (Administration → System → Security). */
    #[Locked]
    public bool $twoFactorRequired = false;

    #[Locked]
    public bool $canManagePasskeys;

    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';

    /** Codes by email as a second factor. */
    #[Locked]
    public bool $emailCodesEnabled = false;

    /** A code is on its way to prove the mailbox before they are switched on. */
    #[Locked]
    public bool $emailCodePending = false;

    public string $emailCode = '';

    /**
     * The providers of single sign-on that know this account.
     *
     * @var list<array{id: int, provider: string, email: ?string, last_login_at: ?string}>
     */
    #[Locked]
    public array $identities = [];

    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
            $this->twoFactorRequired = app(SecurityPolicy::class)->requiresTwoFactor(auth()->user());
        }

        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }

        $this->emailCodesEnabled = auth()->user()->usesEmailCodes();
        $this->emailCodePending = app(EmailCodes::class)->isPending(session()->driver(), 'setup');
        $this->loadIdentities();
    }

    /**
     * Sends the code that proves the mailbox before codes by email are switched on.
     */
    public function sendEmailCode(EmailCodes $codes): void
    {
        if (($problem = $codes->send(auth()->user(), session()->driver(), 'setup')) !== null) {
            $this->addError('emailCode', $problem);

            return;
        }

        $this->emailCodePending = true;
        $this->emailCode = '';

        Flux::toast(text: __('We sent a code to :email.', ['email' => auth()->user()->email]));
    }

    public function enableEmailCodes(EmailCodes $codes): void
    {
        $this->validate(['emailCode' => ['required', 'string', 'max:12']]);

        if (! $codes->check(auth()->user(), session()->driver(), 'setup', $this->emailCode)) {
            $this->emailCodePending = $codes->isPending(session()->driver(), 'setup');
            $this->addError('emailCode', __('The code is not right.'));

            return;
        }

        auth()->user()->forceFill(['email_two_factor_at' => now()])->save();
        Audit::access('auth.two-factor-enabled', auth()->user(), ['method' => 'email']);
        SecurityLog::record('2fa.email-enabled', ['user' => auth()->user()->email], 'notice');

        $this->emailCodesEnabled = true;
        $this->emailCodePending = false;
        $this->emailCode = '';

        Flux::toast(variant: 'success', text: __('Codes by email are on: you will be asked for one after your password.'));
    }

    public function disableEmailCodes(): void
    {
        if ($this->isLastRequiredFactor('email')) {
            Flux::toast(variant: 'warning', text: __('This Studio requires two-factor authentication of your account: set up another second factor first.'));

            return;
        }

        auth()->user()->forceFill(['email_two_factor_at' => null])->save();
        Audit::access('auth.two-factor-disabled', auth()->user(), ['method' => 'email']);
        SecurityLog::record('2fa.email-disabled', ['user' => auth()->user()->email], 'notice');

        $this->emailCodesEnabled = false;

        Flux::toast(text: __('Codes by email are off.'));
    }

    /**
     * Forgets a provider of single sign-on for this account: signing in with it links the account again.
     */
    public function removeIdentity(int $id): void
    {
        $identity = auth()->user()->ssoIdentities()->findOrFail($id);
        $identity->delete();
        Audit::access('auth.sso-unlinked', auth()->user(), ['provider' => $identity->provider]);

        $this->loadIdentities();

        Flux::toast(text: __('Sign-in removed.'));
    }

    public function loadIdentities(): void
    {
        $names = SsoProvider::query()->pluck('name', 'slug');
        $environment = SsoProvider::fromEnvironment();

        $this->identities = auth()->user()->ssoIdentities()->orderBy('provider')->get()
            ->map(fn (SsoIdentity $identity): array => [
                'id' => $identity->id,
                'provider' => $environment?->slug === $identity->provider ? $environment->name : ($names[$identity->provider] ?? $identity->provider),
                'email' => $identity->email,
                'last_login_at' => $identity->last_login_at?->diffForHumans(),
            ])
            ->values()
            ->all();
    }

    /**
     * Required two-factor (Administration → System) keeps at least one second factor in place.
     */
    private function isLastRequiredFactor(string $method): bool
    {
        if (! $this->twoFactorRequired) {
            return false;
        }

        $user = auth()->user();
        $others = array_filter([
            'app' => $method !== 'app' && $user->hasEnabledTwoFactorAuthentication(),
            'passkey' => $method !== 'passkey' ? $user->passkeys()->exists() : $user->passkeys()->count() > 1,
            'email' => $method !== 'email' && $user->usesEmailCodes(),
        ]);

        return $others === [];
    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        // Whoever held the old password is out: every other session closes and every other
        // remember-me cookie dies with its token; this browser stays signed in.
        Auth::logoutOtherDevices($validated['password']);
        SecurityLog::record('password.changed', ['user' => Auth::user()->email], 'notice');

        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(variant: 'success', text: __('Password updated. Your other sessions are closed.'));
    }

    /**
     * Load the user's passkeys.
     */
    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->toArray();
    }

    /**
     * Show the delete confirmation modal.
     */
    public function confirmDelete(int $passkeyId): void
    {
        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    /**
     * Delete the passkey.
     */
    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        if (! $this->deletingPasskeyId) {
            return;
        }

        $passkey = auth()->user()->passkeys()->findOrFail($this->deletingPasskeyId);

        if ($this->isLastRequiredFactor('passkey')) {
            $this->closeDeleteModal();
            Flux::toast(variant: 'warning', text: __('This Studio requires two-factor authentication of your account: set up another second factor first.'));

            return;
        }

        $deletePasskey(auth()->user(), $passkey);

        $this->closeDeleteModal();
        $this->loadPasskeys();
    }

    /**
     * Close the delete confirmation modal.
     */
    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }

    /**
     * Handle the two-factor authentication enabled event.
     */
    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
    }

    /**
     * Disable two-factor authentication for the user.
     */
    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        if ($this->isLastRequiredFactor('app')) {
            Flux::toast(variant: 'warning', text: __('This Studio requires two-factor authentication of your account: set up another second factor first.'));

            return;
        }

        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Security settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Update password')" :subheading="__('Ensure your account is using a long, random password to stay secure')">
        <form method="POST" wire:submit="updatePassword" class="mt-6 space-y-6">
            <flux:input
                wire:model="current_password"
                :label="__('Current password')"
                type="password"
                required
                autocomplete="current-password"
                viewable
            />
            <flux:input
                wire:model="password"
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />
            <flux:input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" data-test="update-password-button">
                    {{ __('Save') }}
                </flux:button>
            </div>
        </form>

        @if ($canManageTwoFactor)
            <section class="mt-12">
                <flux:heading>{{ __('Two-factor authentication') }}</flux:heading>
                <flux:subheading>{{ __('Manage your two-factor authentication settings') }}</flux:subheading>

                <div class="flex flex-col w-full mx-auto space-y-6 text-sm" wire:cloak>
                    @if ($twoFactorEnabled)
                        <div class="space-y-4">
                            <flux:text>
                                {{ __('You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.') }}
                            </flux:text>

                            @if ($twoFactorRequired && ! $emailCodesEnabled && $passkeys === [])
                                <flux:text class="text-xs">{{ __('This Studio requires two-factor authentication of your account: an administrator can turn the requirement off.') }}</flux:text>
                            @else
                                <div class="flex justify-start">
                                    <flux:button
                                        variant="danger"
                                        wire:click="disable"
                                    >
                                        {{ __('Disable 2FA') }}
                                    </flux:button>
                                </div>
                            @endif

                            <livewire:pages::settings.two-factor.recovery-codes :$requiresConfirmation />
                        </div>
                    @else
                        <div class="space-y-4">
                            @if ($twoFactorRequired && ! $emailCodesEnabled && $passkeys === [])
                                <flux:callout variant="warning" icon="shield-exclamation">
                                    <flux:callout.heading>{{ __('Required for your account') }}</flux:callout.heading>
                                    <flux:callout.text>{{ __('This Studio asks for a second factor at every sign-in. Set it up here: the rest of Studio opens once it is confirmed.') }}</flux:callout.text>
                                </flux:callout>
                            @endif

                            <flux:text variant="subtle">
                                {{ __('When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.') }}
                            </flux:text>

                            <flux:modal.trigger name="two-factor-setup-modal">
                                <flux:button
                                    variant="primary"
                                    wire:click="$dispatch('start-two-factor-setup')"
                                >
                                    {{ __('Enable 2FA') }}
                                </flux:button>
                            </flux:modal.trigger>

                            <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                        </div>
                    @endif
                </div>
            </section>
        @endif

        @if ($canManagePasskeys)
            <section class="mt-12">
                <flux:heading>{{ __('Passkeys') }}</flux:heading>
                <flux:subheading>{{ __('Manage your passkeys for passwordless sign-in') }}</flux:subheading>

                <div class="mt-6 flex flex-col w-full mx-auto space-y-6 text-sm" wire:cloak>
                    <div class="border rounded-lg border-zinc-200 dark:border-zinc-700 overflow-hidden">
                        @forelse ($passkeys as $passkey)
                            <div class="flex items-center justify-between p-4 {{ ! $loop->last ? 'border-b border-zinc-200 dark:border-zinc-700' : '' }}">
                                <div class="flex items-center gap-4">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800">
                                        <flux:icon.key class="size-5 text-zinc-500 dark:text-zinc-400" />
                                    </div>
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2.5">
                                            <p class="font-medium tracking-tight">{{ $passkey['name'] }}</p>
                                            @if ($passkey['authenticator'])
                                                <flux:badge size="sm">{{ $passkey['authenticator'] }}</flux:badge>
                                            @endif
                                        </div>
                                        <p class="text-zinc-500 dark:text-zinc-400 text-xs">
                                            {{ __('Added :time', ['time' => $passkey['created_at_diff']]) }}
                                            @if ($passkey['last_used_at_diff'])
                                                <span class="opacity-50 mx-1">/</span>
                                                {{ __('Last used :time', ['time' => $passkey['last_used_at_diff']]) }}
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <flux:button
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    icon:variant="outline"
                                    wire:click="confirmDelete({{ $passkey['id'] }})"
                                    class="text-red-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/50"
                                />
                            </div>
                        @empty
                            <div class="p-8 text-center">
                                <div class="mx-auto mb-4 flex size-14 items-center justify-center rounded-2xl bg-zinc-100 dark:bg-zinc-800">
                                    <flux:icon.key class="size-7 text-zinc-400 dark:text-zinc-500" />
                                </div>
                                <p class="font-medium">{{ __('No passkeys yet') }}</p>
                                <flux:text class="mt-1">{{ __('Add a passkey to sign in without a password') }}</flux:text>
                            </div>
                        @endforelse
                    </div>

                    <x-passkey-registration />

                    <flux:text class="text-xs">{{ __('A passkey also counts as the second factor after your password.') }}</flux:text>
                </div>
            </section>
        @endif

        <section class="mt-12" data-test="email-codes">
            <flux:heading>{{ __('Codes by email') }}</flux:heading>
            <flux:subheading>{{ __('A second factor without an app: after your password, a 6-digit code arrives at :email.', ['email' => auth()->user()->email]) }}</flux:subheading>

            <div class="mt-6 space-y-4 text-sm">
                @if ($emailCodesEnabled)
                    <div class="flex items-center gap-3">
                        <flux:badge color="green" icon="check">{{ __('On') }}</flux:badge>
                        <flux:button variant="danger" size="sm" wire:click="disableEmailCodes">{{ __('Turn off') }}</flux:button>
                    </div>
                @elseif ($emailCodePending)
                    <form wire:submit="enableEmailCodes" class="flex flex-wrap items-end gap-3">
                        <div class="w-48">
                            <flux:input wire:model="emailCode" :label="__('Code from the email')" inputmode="numeric" autocomplete="one-time-code" maxlength="12" />
                        </div>
                        <flux:button type="submit" variant="primary">{{ __('Turn on') }}</flux:button>
                        <flux:button variant="ghost" wire:click="sendEmailCode">{{ __('Send me a new code') }}</flux:button>
                    </form>
                    @error('emailCode')<flux:text color="red">{{ $message }}</flux:text>@enderror
                @else
                    <flux:button variant="primary" icon="envelope" wire:click="sendEmailCode">{{ __('Send me a code to turn them on') }}</flux:button>
                    @error('emailCode')<flux:text color="red">{{ $message }}</flux:text>@enderror
                @endif
            </div>
        </section>

        @if ($identities !== [])
            <section class="mt-12" data-test="sso-identities">
                <flux:heading>{{ __('Single sign-on') }}</flux:heading>
                <flux:subheading>{{ __('The accounts of your organisation that sign in to this one.') }}</flux:subheading>

                <div class="mt-6 border rounded-lg border-zinc-200 dark:border-zinc-700 overflow-hidden">
                    @foreach ($identities as $identity)
                        <div class="flex items-center justify-between p-4 {{ ! $loop->last ? 'border-b border-zinc-200 dark:border-zinc-700' : '' }}" wire:key="identity-{{ $identity['id'] }}">
                            <div class="flex items-center gap-4">
                                <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800">
                                    <flux:icon.building-office-2 class="size-5 text-zinc-500 dark:text-zinc-400" />
                                </div>
                                <div class="space-y-1">
                                    <p class="font-medium tracking-tight">{{ $identity['provider'] }}</p>
                                    <p class="text-zinc-500 dark:text-zinc-400 text-xs">
                                        {{ $identity['email'] }}
                                        @if ($identity['last_login_at'])<span class="opacity-50 mx-1">/</span>{{ __('Last used :time', ['time' => $identity['last_login_at']]) }}@endif
                                    </p>
                                </div>
                            </div>
                            <flux:button variant="ghost" size="sm" icon="trash" wire:click="removeIdentity({{ $identity['id'] }})"
                                wire:confirm="{{ __('Forget this sign-in? Signing in with the provider links the account again.') }}" />
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    </x-pages::settings.layout>

    <flux:modal
        name="delete-passkey-modal"
        class="max-w-md md:min-w-md"
        @close="closeDeleteModal"
        wire:model="showDeleteModal"
    >
        <div class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Remove passkey') }}</flux:heading>
                <flux:text>
                    {{ __('Are you sure you want to remove the passkey ":name"? You will no longer be able to use it to sign in.', ['name' => $deletingPasskeyName]) }}
                </flux:text>
            </div>

            <div class="flex gap-3 justify-end">
                <flux:button
                    variant="outline"
                    wire:click="closeDeleteModal"
                >
                    {{ __('Cancel') }}
                </flux:button>
                <flux:button
                    variant="danger"
                    wire:click="deletePasskey"
                >
                    {{ __('Remove passkey') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</section>
