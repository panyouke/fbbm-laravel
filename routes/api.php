<?php

use App\Http\Controllers\Api\BmShareController;
use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\CardBindingController;
use App\Http\Controllers\Api\CardSessionController;
use App\Http\Controllers\Api\CardWorkerController;
use App\Http\Controllers\Api\PayWayController;
use App\Http\Controllers\Api\PhotonWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 绑卡插件（card-binding）调用：只认 X-Card-Bind-Key
|--------------------------------------------------------------------------
| 与 Go 版保持同一路径与响应结构，插件无需改代码即可切换过来。
*/
Route::prefix('v1/card-bindings')
    ->middleware(\App\Http\Middleware\CardWorkerAuth::class)
    ->group(function () {
        Route::get('pending', [CardWorkerController::class, 'pending']);
        Route::get('timezone', [CardWorkerController::class, 'timezone']);
        Route::post('report', [CardWorkerController::class, 'report']);
        Route::match(['get', 'post'], 'session', [CardWorkerController::class, 'session']);
    });

// PhotonPay 回调：走 RSA 验签，不需要登录
Route::post('notify/photonpay', [PhotonWebhookController::class, 'sms']);

/*
|--------------------------------------------------------------------------
| 后台接口：X-Api-Token
|--------------------------------------------------------------------------
*/
Route::middleware(\App\Http\Middleware\ApiTokenAuth::class)->group(function () {
    // 绑 BM
    Route::get('fbBusiness/adAccounts', [BmShareController::class, 'accounts']);
    Route::post('fbBusiness/shareAdAccounts', [BmShareController::class, 'share']);
    Route::get('fbBusiness/adAccounts/{accountId}/partners', [BmShareController::class, 'partners']);

    // BM 维护与同步
    Route::get('fbBusinesses', [BusinessController::class, 'index']);
    Route::post('fbBusinesses', [BusinessController::class, 'store']);
    Route::delete('fbBusinesses/{id}', [BusinessController::class, 'destroy']);
    Route::post('fbBusinesses/{id}/sync', [BusinessController::class, 'sync']);

    // 支付方式
    Route::get('payWays', [PayWayController::class, 'index']);
    Route::post('payWays', [PayWayController::class, 'store']);
    Route::post('payWays/{id}', [PayWayController::class, 'update']);
    Route::delete('payWays/{id}', [PayWayController::class, 'destroy']);
    Route::post('payWays/{id}/test', [PayWayController::class, 'test']);

    // 绑卡会话
    Route::get('cardSessions', [CardSessionController::class, 'index']);
    Route::post('cardSessions', [CardSessionController::class, 'store']);
    Route::post('cardSessions/{id}', [CardSessionController::class, 'update']);
    Route::delete('cardSessions/{id}', [CardSessionController::class, 'destroy']);

    // 绑卡任务
    Route::get('cardBindings', [CardBindingController::class, 'index']);
    Route::post('cardBindings/start', [CardBindingController::class, 'start']);
    Route::post('cardBindings/reserve', [CardBindingController::class, 'reserve']);
    Route::post('cardBindings/retry', [CardBindingController::class, 'retry']);
    Route::post('cardBindings/timezone', [CardBindingController::class, 'timezone']);
    Route::post('cardBindings/workerKey', [CardBindingController::class, 'workerKey']);
    Route::get('cardWorkers', [CardBindingController::class, 'workers']);
    Route::get('cardPool', [CardBindingController::class, 'pool']);

    // 短信 / OTP 查询
    Route::get('cardSMS', [PhotonWebhookController::class, 'list']);

    // 兼容旧插件里写死的路径：/api/fbBusiness/cardBindings/*
    Route::prefix('fbBusiness/cardBindings')->group(function () {
        Route::get('/', [CardBindingController::class, 'index']);
        Route::post('workerKey', [CardBindingController::class, 'workerKey']);
        Route::post('start', [CardBindingController::class, 'start']);
        Route::post('reserve', [CardBindingController::class, 'reserve']);
        Route::post('retry', [CardBindingController::class, 'retry']);
        Route::post('timezone', [CardBindingController::class, 'timezone']);
    });
});

Route::get('health', fn () => response()->json(['ok' => true, 'time' => now()->toIso8601String()]));