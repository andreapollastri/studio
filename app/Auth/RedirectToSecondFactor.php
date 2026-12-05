<?php

namespace App\Auth;

use App\Audit\Audit;
use App\Models\SsoProvider;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

/**
 * After the password, the second step for every account that has one: an authenticator app, a
 * passkey or security key, or codes by email. Bound in place of Fortify's own step, which knows
 * only the authenticator app.
 */
class RedirectToSecondFactor extends RedirectIfTwoFactorAuthenticatable
{
    public function handle($request, $next)
    {
        $user = $this->validateCredentials($request);

        // "Single sign-on only": everyone but the administrators signs in with the account of the organisation.
        if ($user instanceof User && SsoProvider::isTheOnlyWayIn() && ! $user->isAdmin()) {
            Audit::access('auth.failed', $user, ['reason' => 'single-sign-on-only']);

            throw ValidationException::withMessages([Fortify::username() => __('Sign in with the account of your organisation.')]);
        }

        if ($user instanceof User && ($response = SecondFactor::handOver($request, $user, $request->boolean('remember'))) !== null) {
            return $response;
        }

        return $next($request);
    }
}
