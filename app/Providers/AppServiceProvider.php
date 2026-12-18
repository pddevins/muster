<?php

namespace App\Providers;

use App\Plugins\Google\GoogleAuth;
use App\Muster\ProjectRegistry;
use App\Muster\SourceFactory;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SourceFactory::class);
        $this->app->singleton(ProjectRegistry::class);
        $this->app->singleton(GoogleAuth::class);
    }

    public function boot(): void
    {
        View::composer(['layouts.app', 'layouts::app'], function ($view) {
            $registry = app(ProjectRegistry::class);
            $view->with('nav', $registry->grouped());
            $view->with('navChildren', $registry->visible()->whereNotNull('parent')->groupBy('parent'));
            $view->with('navProblems', $registry->all()->sum(fn ($p) => count($p->problems)));
        });
    }
}
