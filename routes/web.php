<?php

use App\Http\Controllers\Admin\BaseController;
use App\Http\Controllers\Admin\BaseImportController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerTabController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EmployeeImportController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CurrentBaseController;
use App\Http\Controllers\InputController;
use App\Http\Controllers\MissingInputController;
use App\Http\Controllers\PasswordController;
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
Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // 自分のパスワードの変更。タブレットは拠点の共通アカウントなので変えられない
    Route::middleware('role:admin,base_manager,general')->group(function () {
        Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
        Route::put('/password', [PasswordController::class, 'update'])->name('password.update');
    });

    // ヘッダーで拠点を切り替える（2つ以上の拠点を見られる人。選べるのはその人が見られる拠点だけ）
    Route::post('/current-base', [CurrentBaseController::class, 'update'])->name('currentBase.update');

    // ----- 拠点ごとの画面（荷主・従業員・実績はいま選んでいる拠点のものだけ） -----
    Route::middleware('current.base')->group(function () {
        // 工数入力：従業員を選ぶ → ジンジャーから稼働時間を取得 → 荷主に割り振る → 確定
        Route::get('/input', [InputController::class, 'index'])->name('input.index');
        Route::get('/input/{employee}', [InputController::class, 'show'])->name('input.show');
        Route::post('/input/{employee}', [InputController::class, 'store'])->name('input.store');

        // 未入力の一覧：勤怠管理システムに打刻があるのに工数が確定していない人（打刻は夜間に取り込む）。
        // タブレットは工数入力しかしないので見られない
        Route::get('/missing-inputs', [MissingInputController::class, 'index'])
            ->middleware('role:admin,base_manager,general')->name('missingInputs.index');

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
                // 荷主の並び替え（一覧でドラッグ）。工数入力の「全て」タブの並びになる
                Route::post('customers-order', [CustomerController::class, 'reorder'])->name('customers.reorder');
                Route::resource('customers', CustomerController::class)->except('show');
                // ジンジャーでいまの拠点の勤務地にいる従業員から選んで取り込む（登録済みの人は氏名だけ合わせる）
                Route::get('employees-import', [EmployeeImportController::class, 'index'])->name('employees.import');
                Route::post('employees-import', [EmployeeImportController::class, 'store'])->name('employees.import.store');
                // 全拠点の従業員を、それぞれの勤務地の拠点にまとめて取り込む（管理者のみ）
                Route::post('employees-import-all', [EmployeeImportController::class, 'storeAll'])
                    ->middleware('role:admin')->name('employees.import.storeAll');
                // 手入力での新規登録は管理者のみ。編集は、拠点責任者は氏名とジンジャー従業員ID以外を変えられる
                Route::resource('employees', EmployeeController::class)
                    ->except('show')
                    ->middlewareFor(['create', 'store'], 'role:admin');

                // 工数入力画面の荷主タブ。タブの並びとタブの中の荷主の並びはドラッグで変える
                Route::post('customer-tabs-order', [CustomerTabController::class, 'reorder'])->name('customer-tabs.reorder');
                Route::post('customer-tabs/{customerTab}/customer-order', [CustomerTabController::class, 'reorderCustomers'])->name('customer-tabs.customers.reorder');
                Route::resource('customer-tabs', CustomerTabController::class)
                    ->except('show')
                    ->parameters(['customer-tabs' => 'customerTab']);
            });
        });
    });

    // ----- 分析はユーザーマスタで「分析を見られる」をオンにした人だけ（拠点をまたいで見るので、ヘッダーで選んだ拠点には絞らない） -----
    Route::get('/analysis', [AnalysisController::class, 'index'])->middleware('can:viewAnalysis')->name('analysis.index');

    // ----- 拠点・ユーザーマスタは管理者のみ（ユーザー登録は管理者だけができる） -----
    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        // ジンジャーの勤務地一覧から選んで、拠点に取り込む（登録済みの拠点は勤務地ID・拠点名を合わせる）
        Route::get('bases-import', [BaseImportController::class, 'index'])->name('bases.import');
        Route::post('bases-import', [BaseImportController::class, 'store'])->name('bases.import.store');
        Route::resource('bases', BaseController::class)->except(['create', 'store', 'show'])->parameters(['bases' => 'base']);
        Route::resource('users', UserController::class)->except('show');
    });
});
