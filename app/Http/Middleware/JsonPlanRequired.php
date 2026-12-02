<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Vendor store/publish actions redirect to "My plan" when the user has no active plan.
 * A browser follows that redirect, but the React app (Bearer token / JSON) would follow it to an
 * HTML page and report success although nothing was saved. For those requests, answer with a
 * clear JSON error instead.
 */
class JsonPlanRequired
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (!$response instanceof RedirectResponse) {
            return $response;
        }
        if (!$request->expectsJson() && !$request->bearerToken()) {
            return $response;
        }
        if (!\Route::has('user.plan')) {
            return $response;
        }

        $planPath = parse_url(route('user.plan'), PHP_URL_PATH);
        $targetPath = parse_url($response->getTargetUrl(), PHP_URL_PATH);
        if (!$planPath || $planPath !== $targetPath) {
            return $response;
        }

        return response()->json([
            'status' => 0,
            'code' => 'plan_required',
            'message' => __('You need an active plan to publish. Choose a plan under "My plan", or save as draft.'),
            'plan_url' => route('user.plan'),
        ], 402);
    }
}
