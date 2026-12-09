<?php

namespace App\Providers;

use App\Support\Docs;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Docs::class);
    }

    public function boot(): void
    {
        View::composer(['layouts.app', 'docs.*'], function ($view) {
            $view->with('navigation', app(Docs::class)->navigation());
        });
    }
}
