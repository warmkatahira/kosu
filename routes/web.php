<?php

use App\Http\Controllers\Admin\BaseController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerTabController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EmployeeImportController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CurrentBaseController;
use App\Http\Controllers\InputController;
use App\Http\Controllers\WorkRecordController;
use Illuminate\Support\Facades\Route;

// 未ログインならログイン画面、ログイン済みなら工数入力へ
Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'input.index' : 'login');
});

// ----- 未ログインユーザー向け -----
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

// ----- ログイン必須 -----
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // 管理者がヘッダーで拠点を切り替える（それ以外は所属拠点で固定）
    Route::post('/current-base', [CurrentBaseController::class, 'update'])
        ->middleware('role:admin')->name('currentBase.update');

    // ----- 拠点ごとの画面（荷主・従業員・実績はいま選んでいる拠点のものだけ） -----
    Route::middleware('current.base')->group(function () {
        // 工数入力：従業員を選ぶ → ジンジャーから稼働時間を取得 → 荷主に割り振る → 確定
        Route::get('/input', [InputController::class, 'index'])->name('input.index');
        Route::get('/input/{employee}', [InputController::class, 'show'])->name('input.show');
        Route::post('/input/{employee}', [InputController::class, 'store'])->name('input.store');

        // 実績の確認・修正と、荷主・従業員・タブのマスタは拠点責任者・管理者。
        // 拠点責任者は所属拠点で固定されるので、自拠点のものしか見られない・変えられない
        Route::middleware('role:admin,base_manager')->group(function () {
            Route::get('/work-records', [WorkRecordController::class, 'index'])->name('workRecords.index');
            Route::get('/work-records-export', [WorkRecordController::class, 'export'])->name('workRecords.export');
            Route::delete('/work-records/{workRecord}', [WorkRecordController::class, 'destroy'])->name('workRecords.destroy');

            Route::prefix('admin')->name('admin.')->group(function () {
                // 荷主のCSV出力・取り込み（取り込みはIDで突合。IDが空の行は新規追加）
                Route::get('customers-export', [CustomerController::class, 'export'])->name('customers.export');
                Route::post('customers-import', [CustomerController::class, 'import'])->name('customers.import');
                Route::resource('customers', CustomerController::class)->except('show');
                // ジンジャーの従業員一覧から選んで、いまの拠点に取り込む（登録済みの人は氏名を合わせる）
                Route::get('employees-import', [EmployeeImportController::class, 'index'])->name('employees.import');
                Route::post('employees-import', [EmployeeImportController::class, 'store'])->name('employees.import.store');
                Route::resource('employees', EmployeeController::class)->except('show');

                // 工数入力画面の荷主タブ
                Route::resource('customer-tabs', CustomerTabController::class)
                    ->except('show')
                    ->parameters(['customer-tabs' => 'customerTab']);
            });
        });
    });

    // ----- 拠点・ユーザーマスタは管理者のみ（ユーザー登録は管理者だけができる） -----
    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::resource('bases', BaseController::class)->except('show')->parameters(['bases' => 'base']);
        Route::resource('users', UserController::class)->except('show');
    });
});
