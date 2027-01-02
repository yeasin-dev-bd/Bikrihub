<?php

namespace App\Http\Middleware;

use App\Domain\Customers\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A signed-in shopper whose profile is missing mobile / district / thana / delivery
 * address (typical right after Google sign-in) is sent to complete-profile first,
 * wherever they try to go. The form itself, sign-out, Google routes, Livewire
 * updates (the form posts through them) and the admin area stay reachable.
 */
class EnsureProfileComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $customer = $request->user('customer');
        if (! $customer instanceof Customer || $request->expectsJson()) {
            return $next($request);
        }
        $route = $request->route()?->getName();
        if (in_array($route, ['account.complete-profile', 'account.logout', 'account.google', 'account.google.callback'], true)
            || $request->is('livewire/*', config('hellosquare.admin_path').'/*', 'up')) {
            return $next($request);
        }
        if (! $customer->profileComplete()) {
            return redirect()->route('account.complete-profile');
        }

        return $next($request);
    }
}
