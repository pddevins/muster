<?php

namespace App\Http\Controllers;

use App\Plugins\Google\GoogleAuth;
use Illuminate\Http\Request;
use Throwable;

class GoogleController extends Controller
{
    public function connect(Request $request, GoogleAuth $auth)
    {
        abort_unless(\App\Plugins\Plugins::on('google'), 404);
        // Loopback redirect on whatever host you're browsing from (localhost or 127.0.0.1).
        $redirect = $request->getSchemeAndHttpHost().'/google/callback';

        return redirect()->away($auth->authorizationUrl($redirect));
    }

    public function callback(Request $request, GoogleAuth $auth)
    {
        abort_unless(\App\Plugins\Plugins::on('google'), 404);
        if ($request->filled('error')) {
            return redirect()->route('settings')->with('error', 'Google sign-in was cancelled: '.$request->query('error'));
        }

        try {
            $auth->handleCallback((string) $request->query('state'), (string) $request->query('code'));
        } catch (Throwable $e) {
            return redirect()->route('settings')->with('error', $e->getMessage());
        }

        return redirect()->route('settings')->with('status', 'Google connected.');
    }

    public function disconnect(GoogleAuth $auth)
    {
        $auth->disconnect();

        return redirect()->route('settings')->with('status', 'Google disconnected and the token revoked.');
    }
}
