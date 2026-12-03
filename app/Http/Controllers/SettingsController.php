<?php

namespace App\Http\Controllers;

use App\Console\Commands\MusterDigest;
use App\Muster\Alerts\Ntfy;
use App\Plugins\Google\GoogleAuth;
use App\Plugins\Google\GoogleCalendar;
use App\Muster\ProjectRegistry;
use App\Muster\SourceFactory;
use Illuminate\Support\Facades\Cache;

class SettingsController extends Controller
{
    public function show(ProjectRegistry $registry, GoogleAuth $google, SourceFactory $sources)
    {
        return view('settings', [
            'projects' => $registry->all(),
            'google' => $google,
            'types' => $sources->types(),
            'registryPath' => config('muster.registry'),
            'ntfy' => app(Ntfy::class),
            'plugins' => \App\Plugins\Plugins::enabled(),
        ]);
    }

    public function ntfyTest(Ntfy $ntfy)
    {
        try {
            $ntfy->send('Muster test', 'Alerts from Muster will look like this.', 3, ['white_check_mark']);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Test notification sent.');
    }

    public function digest(Ntfy $ntfy, SourceFactory $sources, GoogleCalendar $calendar)
    {
        try {
            $text = app(MusterDigest::class)->build($sources, $calendar);
            $ntfy->send('Today: '.now(config('muster.timezone'))->format('l, M j'), $text, 3, ['sunrise']);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Digest sent.');
    }

    public function refresh()
    {
        Cache::flush();

        return back()->with('status', 'Cached service checks and Google data cleared.');
    }
}
