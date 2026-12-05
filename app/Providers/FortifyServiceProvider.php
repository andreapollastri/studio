<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Auth\RedirectToSecondFactor;
use App\Auth\SecondFactor;
use App\Http\Responses\LogoutResponse;
use App\Http\Responses\QuietPasswordResetLinkResponse;
use App\Models\SsoProvider;
use App\Models\User;
use App\Sso\SsoSession;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkeys;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // "Forgot your password?" says the same whether the address is an account or not.
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, QuietPasswordResetLinkResponse::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, QuietPasswordResetLinkResponse::class);

        // Signed in through a provider set up for it: signed out there too.
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);

        // After the password: the authenticator app, a passkey or security key, or a code by email.
        $this->app->bind(RedirectIfTwoFactorAuthenticatable::class, RedirectToSecondFactor::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);

        // "Single sign-on only": the password and the passkeys stay for the administrators, the way back
        // in when the provider is down (the password: App\Auth\RedirectToSecondFactor).
        Passkeys::authorizeLoginUsing(fn (Request $request, PasskeyUser $user): bool => ! SsoProvider::isTheOnlyWayIn() || ($user instanceof User && $user->isAdmin()));
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(function (Request $request) {
            $ssoOnly = SsoProvider::isTheOnlyWayIn();

            return view('pages::auth.login', [
                'providers' => SsoProvider::usable(),
                'ssoOnly' => $ssoOnly,
                // With single sign-on only, the password form waits behind ?local=1 for the administrators.
                'passwordSignIn' => ! $ssoOnly || $request->boolean('local'),
            ]);
        });
        Fortify::verifyEmailView(fn () => view('pages::auth.verify-email'));
        Fortify::twoFactorChallengeView(function (Request $request) {
            $user = User::query()->whereKey($request->session()->get('login.id'))->first();

            return view('pages::auth.two-factor-challenge', ['methods' => $user === null ? [] : SecondFactor::methods($user)]);
        });
        Fortify::confirmPasswordView(fn (Request $request) => view('pages::auth.confirm-password', [
            'provider' => SsoSession::of($request, $request->user()),
            'passkeys' => (bool) $request->user()?->passkeys()->exists(),
        ]));
        Fortify::registerView(fn () => view('pages::auth.register'));
        Fortify::resetPasswordView(fn () => view('pages::auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn () => view('pages::auth.forgot-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        // Five attempts a minute on one account from one address, and a ceiling per address
        // whatever the accounts tried; on a server fail2ban then bans the address (security log).
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            return [
                Limit::perMinute((int) config('studio.security.login_per_minute', 5))->by($throttleKey),
                Limit::perMinute((int) config('studio.security.login_per_ip_per_minute', 20))->by('ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
