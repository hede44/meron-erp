<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetUserLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supportedLocales = array_keys(config('erp.locales', ['ckb' => [], 'en' => [], 'ar' => []]));

        $locale = $request->session()->get('erp_locale')
            ?? $request->user()?->locale
            ?? config('app.locale', 'ckb');

        if (! in_array($locale, $supportedLocales, true)) {
            $locale = 'ckb';
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
