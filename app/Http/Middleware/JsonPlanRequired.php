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
        $planPath = \Route::has('user.plan') ? parse_url(route('user.plan'), PHP_URL_PATH) : null;
        $targetPath = parse_url($response->getTargetUrl(), PHP_URL_PATH);
        if (!$planPath || $planPath !== $targetPath) {
            return $this->offSiteRedirectAsJson($request, $response);
        }

        return response()->json([
            'status' => 0,
            'code' => 'plan_required',
            'message' => __('You need an active plan to publish. Choose a plan under "My plan", or save as draft.'),
            'plan_url' => route('user.plan'),
        ], 402);
    }

    /**
     * Vendor actions (publish/hide, delete, restore…) end with redirect()->back(). For the React
     * app "back" is its own origin, so fetch follows a cross-origin redirect and fails with
     * "Failed to fetch". Answer those with the flashed message as JSON instead.
     */
    protected function offSiteRedirectAsJson(Request $request, RedirectResponse $response)
    {
        if (!$request->is('user/*')) {
            return $response;
        }
        $targetHost = parse_url($response->getTargetUrl(), PHP_URL_HOST);
        if (!$targetHost || strcasecmp($targetHost, $request->getHost()) === 0) {
            return $response;
        }

        $session = $request->hasSession() ? $request->session() : null;
        $error = null;
        foreach (['error', 'danger', 'warning'] as $key) {
            if ($session && $session->has($key)) {
                $error = $session->pull($key);
                break;
            }
        }
        if ($error !== null) {
            return response()->json(['status' => 0, 'message' => (string) $error], 422);
        }

        $message = $session ? $session->pull('success') : null;

        return response()->json([
            'status'  => 1,
            'message' => (string) ($message ?: __('Update success!')),
        ]);
    }
}
