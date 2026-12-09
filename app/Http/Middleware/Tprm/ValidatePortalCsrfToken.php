<?php

namespace App\Http\Middleware\Tprm;

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Portal-isolated CSRF middleware for the Vendor Portal (`tprm-portal` group).
 *
 * The Vendor Portal uses its own session cookie (`*-tprm-portal`), separate
 * from the internal ERM session. If both surfaces share Laravel's default
 * `XSRF-TOKEN` cookie at `path=/`, an open ERM tab polling notifications
 * overwrites `XSRF-TOKEN` with the ERM session's token and causes every
 * Vendor Portal POST to fail with HTTP 419 Page Expired.
 *
 * This middleware isolates the XSRF cookie name (`TPRM-XSRF-TOKEN`) and header
 * (`X-TPRM-XSRF-TOKEN`) scoped to `/vendor-portal`, while retaining full
 * compatibility with `_token`, `X-CSRF-TOKEN`, and `X-XSRF-TOKEN`.
 */
class ValidatePortalCsrfToken extends ValidateCsrfToken
{
    public const COOKIE_NAME = 'TPRM-XSRF-TOKEN';

    public const HEADER_NAME = 'X-TPRM-XSRF-TOKEN';

    protected function getTokenFromRequest($request)
    {
        $token = $request->input('_token') ?: $request->header('X-CSRF-TOKEN');

        if (! $token && $header = $request->header(self::HEADER_NAME)) {
            try {
                $token = CookieValuePrefix::remove($this->encrypter->decrypt($header, static::serialized()));
            } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                $token = '';
            }
        }

        return $token ?: parent::getTokenFromRequest($request);
    }

    protected function newCookie($request, $config)
    {
        return new Cookie(
            self::COOKIE_NAME,
            $request->session()->token(),
            $this->availableAt(60 * $config['lifetime']),
            '/vendor-portal',
            $config['domain'],
            $config['secure'],
            false,
            false,
            $config['same_site'] ?? null,
            $config['partitioned'] ?? false
        );
    }
}
