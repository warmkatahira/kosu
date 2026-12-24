<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ジンジャーにいて未登録の従業員を登録する。登録した人もその日のうちに打刻を取り込めるよう、打刻の取り込みより前に行う
Schedule::command('kosu:import-employees')
    ->dailyAt('02:30')
    ->withoutOverlapping();

// ジンジャーの打刻を取り込む（過去10日ぶん）。打刻があるのに工数が無い日が「未入力」の一覧に出る
Schedule::command('kosu:check-attendances --days=10')
    ->dailyAt('03:00')
    ->withoutOverlapping();
