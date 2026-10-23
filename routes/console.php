<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ジンジャーの打刻を取り込む（過去10日ぶん）。打刻があるのに工数が無い日が「未入力」の一覧に出る
Schedule::command('kosu:check-attendances --days=10')
    ->dailyAt('03:00')
    ->withoutOverlapping();
