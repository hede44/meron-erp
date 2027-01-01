<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictCashierToPos
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($user->can('access_retail_pos') && ! $user->can('view_dashboard')) {
            if ($request->routeIs('filament.admin.auth.logout')) {
                return $next($request);
            }

            if ($request->is('admin') || $request->routeIs('filament.admin.pages.dashboard')) {
                return redirect()->route('erp.pos');
            }

            abort(403, 'Cashier accounts may only access the POS screen.');
        }

        return $next($request);
    }
}
