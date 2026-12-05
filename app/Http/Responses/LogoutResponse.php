<?php

namespace App\Http\Responses;

use App\Sso\SsoSession;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * After signing out: the provider of single sign-on too, when it is set up for it. The sign-out
 * is a form, and the content security policy keeps forms (and their redirects) on Studio: a page
 * leads on to the provider instead of a redirect.
 */
class LogoutResponse implements LogoutResponseContract
{
    public function toResponse($request): Response
    {
        $providerUrl = $request->attributes->get(SsoSession::END_SESSION_URL);

        if ($request->wantsJson()) {
            return new JsonResponse(is_string($providerUrl) && $providerUrl !== '' ? ['redirect' => $providerUrl] : '', is_string($providerUrl) && $providerUrl !== '' ? 200 : 204);
        }

        if (is_string($providerUrl) && $providerUrl !== '') {
            return response()->view('pages::auth.signing-out', ['url' => $providerUrl]);
        }

        return redirect(Fortify::redirects('logout', '/'));
    }
}
