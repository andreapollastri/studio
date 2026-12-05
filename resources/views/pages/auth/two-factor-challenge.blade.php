<x-layouts::auth :title="__('Two-factor authentication')">
    <div class="flex flex-col gap-6">
        @unless (in_array('app', $methods, true))
            <x-auth-header
                :title="__('Two-factor authentication')"
                :description="in_array('passkey', $methods, true) ? __('Use a passkey or a security key of this account.') : (in_array('email', $methods, true) ? __('We can send a 6-digit code to your email.') : __('Sign in again to go on.'))"
            />
        @endunless

        @if (in_array('passkey', $methods, true))
            <x-passkey-verify
                options-route="two-factor.passkey.options"
                submit-route="two-factor.passkey"
                :label="__('Use a passkey or a security key')"
                :loading-label="__('Confirming...')"
                :separator="in_array('app', $methods, true) ? __('Or use the authenticator app') : (in_array('email', $methods, true) ? __('Or') : false)"
            />
        @endif

        @if (in_array('app', $methods, true))
        <div
            class="relative w-full h-auto"
            x-cloak
            x-data="{
                showRecoveryInput: @js($errors->has('recovery_code')),
                code: '',
                recovery_code: '',
                focusOtp() {
                    this.$nextTick(() => this.$refs.otp?.querySelector('input')?.focus());
                },
                init() {
                    if (! this.showRecoveryInput) {
                        this.focusOtp();
                    }
                },
                toggleInput() {
                    this.showRecoveryInput = !this.showRecoveryInput;

                    this.code = '';
                    this.recovery_code = '';

                    $nextTick(() => {
                        this.showRecoveryInput
                            ? this.$refs.recovery_code?.focus()
                            : this.focusOtp();
                    });
                },
            }"
        >
            <div x-show="!showRecoveryInput">
                <x-auth-header
                    :title="__('Authentication code')"
                    :description="__('Enter the authentication code provided by your authenticator application.')"
                />
            </div>

            <div x-show="showRecoveryInput">
                <x-auth-header
                    :title="__('Recovery code')"
                    :description="__('Please confirm access to your account by entering one of your emergency recovery codes.')"
                />
            </div>

            <form method="POST" action="{{ route('two-factor.login.store') }}">
                @csrf

                <div class="space-y-5 text-center">
                    <div x-show="!showRecoveryInput">
                        <div class="flex items-center justify-center my-5" x-ref="otp">
                            <flux:otp
                                x-model="code"
                                length="6"
                                name="code"
                                label="OTP Code"
                                label:sr-only
                                class="mx-auto"
                             />
                        </div>
                    </div>

                    <div x-show="showRecoveryInput">
                        <div class="my-5">
                            <flux:input
                                type="text"
                                name="recovery_code"
                                x-ref="recovery_code"
                                x-bind:required="showRecoveryInput"
                                autocomplete="one-time-code"
                                x-model="recovery_code"
                            />
                        </div>

                        @error('recovery_code')
                            <flux:text color="red">
                                {{ $message }}
                            </flux:text>
                        @enderror
                    </div>

                    <flux:button
                        variant="primary"
                        type="submit"
                        class="w-full"
                    >
                        {{ __('Continue') }}
                    </flux:button>
                </div>

                <div class="mt-5 space-x-0.5 text-sm leading-5 text-center">
                    <span class="opacity-50">{{ __('or you can') }}</span>
                    <div class="inline font-medium underline cursor-pointer opacity-80">
                        <span x-show="!showRecoveryInput" @click="toggleInput()">{{ __('login using a recovery code') }}</span>
                        <span x-show="showRecoveryInput" @click="toggleInput()">{{ __('login using an authentication code') }}</span>
                    </div>
                </div>
            </form>
        </div>
        @endif

        @if (in_array('email', $methods, true))
            <form method="POST" action="{{ route('email-code.resend') }}" class="text-center">
                @csrf
                <flux:button type="submit" variant="ghost" size="sm" icon="envelope">{{ __('Send me a code by email instead') }}</flux:button>
            </form>
        @endif

        <flux:link :href="route('login')" class="text-center text-sm">{{ __('Back to sign in') }}</flux:link>
    </div>
</x-layouts::auth>
