<?php

namespace App\Providers;

use App\Support\Jinjer\JinjerClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(JinjerClient::class, fn () => new JinjerClient(
            baseUrl: config('services.jinjer.base_url'),
            apiKey: config('services.jinjer.api_key'),
            apiSecret: config('services.jinjer.api_secret'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
