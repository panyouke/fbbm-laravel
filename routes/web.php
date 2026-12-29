<?php

use App\Http\Controllers\FbOpsController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [FbOpsController::class, 'dashboard'])->name('dashboard');

    // BM 管理
    Route::get('bms', [FbOpsController::class, 'bms'])->name('bms');
    Route::post('bms', [FbOpsController::class, 'bmStore'])->name('bms.store');
    Route::put('bms/{id}', [FbOpsController::class, 'bmUpdate'])->name('bms.update');
    Route::delete('bms/{id}', [FbOpsController::class, 'bmDestroy'])->name('bms.destroy');
    Route::post('bms/{id}/sync', [FbOpsController::class, 'bmSync'])->name('bms.sync');

    // 广告账户
    Route::get('accounts', [FbOpsController::class, 'accounts'])->name('accounts');
    Route::post('accounts', [FbOpsController::class, 'accountStore'])->name('accounts.store');
    Route::post('accounts/{id}/clear-block', [FbOpsController::class, 'accountClearBlock'])->name('accounts.clearBlock');
    Route::delete('accounts/{id}', [FbOpsController::class, 'accountDestroy'])->name('accounts.destroy');

    // 绑 BM 授权
    Route::get('share', [FbOpsController::class, 'sharePage'])->name('share');
    Route::post('share', [FbOpsController::class, 'shareStore'])->name('share.store');

    // 绑卡
    Route::get('cards', [FbOpsController::class, 'cards'])->name('cards');
    Route::post('cards/start', [FbOpsController::class, 'cardStart'])->name('cards.start');
    Route::post('cards/retry', [FbOpsController::class, 'cardRetry'])->name('cards.retry');
    Route::post('cards/timezone', [FbOpsController::class, 'cardTimezone'])->name('cards.timezone');
    Route::post('payWays', [FbOpsController::class, 'payWayStore'])->name('payWays.store');
    Route::delete('payWays/{id}', [FbOpsController::class, 'payWayDestroy'])->name('payWays.destroy');
    Route::post('payWays/{id}/test', [FbOpsController::class, 'payWayTest'])->name('payWays.test');

    // 卡池 / 验证码
    Route::get('pool', [FbOpsController::class, 'pool'])->name('pool');
    Route::get('sms', [FbOpsController::class, 'sms'])->name('sms');

    // 设置
    Route::get('settings/api', [FbOpsController::class, 'settings'])->name('settings.api');
    Route::post('settings/api/keys', [FbOpsController::class, 'keyStore'])->name('settings.api.keys');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';