<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function redirectCustomerAfterLogin(Request $request): RedirectResponse
    {
        $intendedUrl = $request->session()->get('url.intended');
        $intendedPath = is_string($intendedUrl) ? parse_url($intendedUrl, PHP_URL_PATH) : null;

        if (is_string($intendedPath) && preg_match('#^/admin(?:/|$)#', $intendedPath) === 1) {
            $request->session()->forget('url.intended');

            return redirect()->route('store.home');
        }

        return redirect()->intended(route('store.home'));
    }
}
