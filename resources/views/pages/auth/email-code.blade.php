<x-layouts::auth :title="__('Code by email')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Check your email')"
            :description="__('We sent a 6-digit code to :email. It works for :minutes minutes, in this browser.', ['email' => $email, 'minutes' => $minutes])"
        />

        <x-auth-session-status class="text-center" :status="$status" />

        <form method="POST" action="{{ route('email-code.store') }}" class="flex flex-col gap-6">
            @csrf

            <flux:input
                name="code"
                :label="__('Code from the email')"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="12"
                required
                autofocus
            />

            <flux:button variant="primary" type="submit" class="w-full" :disabled="! $pending" data-test="email-code-button">
                {{ __('Continue') }}
            </flux:button>
        </form>

        <form method="POST" action="{{ route('email-code.resend') }}" class="flex items-center justify-center gap-2 text-sm">
            @csrf
            <flux:button type="submit" variant="ghost" size="sm">{{ __('Send me a new code') }}</flux:button>
            <flux:link :href="route('login')">{{ __('Back to sign in') }}</flux:link>
        </form>
    </div>
</x-layouts::auth>
