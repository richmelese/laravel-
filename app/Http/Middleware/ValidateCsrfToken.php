<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken as Middleware;

class ValidateCsrfToken extends Middleware
{
    /**
     * Skip CSRF for requests authenticated with a Sanctum Bearer token (the React SPA
     * calls web routes like /user/car/store with `Authorization: Bearer …`, no session).
     *
     * CSRF only protects cookie/session auth; a cross-site page cannot attach an
     * Authorization header, and the route's auth:sanctum middleware still validates
     * the token. Other exceptions still come from bootstrap/app.php validateCsrfTokens().
     *
     * Note: Laravel's handle() checks isReading / inExceptArray / tokensMatch — it never
     * called the old shouldPassThrough() override, so the bypass has to live here.
     */
    protected function inExceptArray($request)
    {
        if ($request->bearerToken()) {
            return true;
        }

        return parent::inExceptArray($request);
    }
}
