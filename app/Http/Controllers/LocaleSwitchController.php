<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleSwitchController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        $supportedLocales = array_keys(config('erp.locales', ['ckb' => [], 'en' => [], 'ar' => []]));

        if (! in_array($locale, $supportedLocales, true)) {
            abort(400, 'Unsupported locale.');
        }

        $request->session()->put('erp_locale', $locale);

        if ($user = $request->user()) {
            $user->forceFill(['locale' => $locale])->save();
        }

        return redirect()->back();
    }
}
