<x-layouts::auth :title="__('Log in')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Log in to your account')" :description="__('Enter your email and password below to log in')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        @error('sso')
            <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
        @enderror

        @if ($providers->isNotEmpty())
            <div class="grid gap-2" data-test="sso-providers">
                @foreach ($providers as $provider)
                    <flux:button :href="route('sso.redirect', $provider->slug)" variant="{{ $ssoOnly ? 'primary' : 'outline' }}" icon="building-office-2" class="w-full">
                        {{ __('Continue with :provider', ['provider' => $provider->name]) }}
                    </flux:button>
                @endforeach
            </div>

            @if ($passwordSignIn)
                <div class="relative">
                    <div class="absolute inset-0 flex items-center"><div class="w-full border-t border-zinc-200 dark:border-zinc-700"></div></div>
                    <div class="relative flex justify-center text-xs uppercase">
                        <span class="px-2 text-zinc-500 dark:text-zinc-400 bg-white dark:bg-zinc-900">{{ __('Or') }}</span>
                    </div>
                </div>
            @endif
        @endif

        @if ($passwordSignIn)
        <x-passkey-verify />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-6">
            @csrf

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                placeholder="email@example.com"
            />

            <!-- Password -->
            <div class="relative">
                <flux:input
                    name="password"
                    :label="__('Password')"
                    type="password"
                    required
                    autocomplete="current-password"
                    :placeholder="__('Password')"
                    viewable
                />

                @if (Route::has('password.request'))
                    <flux:link class="absolute top-0 text-sm end-0" :href="route('password.request')" wire:navigate>
                        {{ __('Forgot your password?') }}
                    </flux:link>
                @endif
            </div>

            <!-- Remember Me -->
            <flux:checkbox name="remember" :label="__('Remember me')" :checked="old('remember')" />

            <div class="flex items-center justify-end">
                <flux:button variant="primary" type="submit" class="w-full" data-test="login-button">
                    {{ __('Log in') }}
                </flux:button>
            </div>
        </form>
        @else
            <flux:text class="text-center text-xs">
                {{ __('Single sign-on only.') }}
                <flux:link :href="route('login', ['local' => 1])" class="text-xs">{{ __('Administrator? Sign in with a password') }}</flux:link>
            </flux:text>
        @endif

        @if (Route::has('register'))
            <div class="space-x-1 text-sm text-center rtl:space-x-reverse text-zinc-600 dark:text-zinc-400">
                <span>{{ __('Don\'t have an account?') }}</span>
                <flux:link :href="route('register')" wire:navigate>{{ __('Sign up') }}</flux:link>
            </div>
        @else
            <flux:text class="text-center text-xs">{{ __('Invite-only access: ask an administrator to add you.') }}</flux:text>
        @endif
    </div>
</x-layouts::auth>
