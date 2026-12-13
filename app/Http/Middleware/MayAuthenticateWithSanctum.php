<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MayAuthenticateWithSanctum
{
    public function handle(Request $request, \Closure $next)
    {
        auth()->shouldUse('sanctum');

        // Resolve the token's user now, before any controller code runs. Otherwise the first
        // lookup can happen inside an Eloquent eager load (e.g. `with('hasWishList')`, whose
        // constraint calls auth()->id()). Eloquent switches relation constraints off while it
        // builds eager-load relations, so Sanctum's `$token->tokenable` query loses its
        // "where id = ?" and returns the first user in the table — the request then acts as
        // the wrong user.
        auth()->user();

        return $next($request);
    }
}
