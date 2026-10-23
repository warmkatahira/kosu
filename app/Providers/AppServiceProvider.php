<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Jinjer\JinjerClient;
use Illuminate\Support\Facades\Gate;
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
        // 分析の画面は、ユーザーマスタで「分析を見られる」をオンにした人だけ（権限には関係しない）
        Gate::define('viewAnalysis', fn (User $user) => $user->can_view_analysis);
    }
}
