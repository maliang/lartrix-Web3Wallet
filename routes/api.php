<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web3Wallet API Routes
|--------------------------------------------------------------------------
*/

Route::prefix('admin/web3wallet')->middleware(['auth:admin'])->group(function () {
    // Schema 路由
    Route::get('/schema/{page}', [\Modules\Web3Wallet\Http\Controllers\Admin\SchemaController::class, 'show']);

    // 链管理
    Route::apiResource('chains', \Modules\Web3Wallet\Http\Controllers\Admin\ChainController::class);

    // 钱包管理
    Route::apiResource('wallets', \Modules\Web3Wallet\Http\Controllers\Admin\WalletController::class);
    Route::post('wallets/{wallet}/sync-balance', [\Modules\Web3Wallet\Http\Controllers\Admin\WalletController::class, 'syncBalance']);

    // 代币管理
    Route::apiResource('tokens', \Modules\Web3Wallet\Http\Controllers\Admin\TokenController::class);

    // 交易管理
    Route::apiResource('transactions', \Modules\Web3Wallet\Http\Controllers\Admin\TransactionController::class)->only(['index', 'show']);
    Route::post('transactions/{transaction}/check-status', [\Modules\Web3Wallet\Http\Controllers\Admin\TransactionController::class, 'checkStatus']);

    // 发送交易
    Route::post('transfer', [\Modules\Web3Wallet\Http\Controllers\Admin\TransferController::class, 'transfer']);
    Route::post('transfer-token', [\Modules\Web3Wallet\Http\Controllers\Admin\TransferController::class, 'transferToken']);
});

// 会员钱包 API（如果启用会员关联）
Route::prefix('member/web3wallet')->middleware(['auth:member'])->group(function () {
    // 我的钱包
    Route::get('wallets', [\Modules\Web3Wallet\Http\Controllers\Member\WalletController::class, 'index']);
    Route::post('wallets', [\Modules\Web3Wallet\Http\Controllers\Member\WalletController::class, 'store']);
    Route::get('wallets/{wallet}', [\Modules\Web3Wallet\Http\Controllers\Member\WalletController::class, 'show']);
    Route::post('wallets/{wallet}/sync-balance', [\Modules\Web3Wallet\Http\Controllers\Member\WalletController::class, 'syncBalance']);

    // 我的交易
    Route::get('transactions', [\Modules\Web3Wallet\Http\Controllers\Member\TransactionController::class, 'index']);
    Route::get('transactions/{transaction}', [\Modules\Web3Wallet\Http\Controllers\Member\TransactionController::class, 'show']);

    // 发送交易
    Route::post('transfer', [\Modules\Web3Wallet\Http\Controllers\Member\TransferController::class, 'transfer']);
    Route::post('transfer-token', [\Modules\Web3Wallet\Http\Controllers\Member\TransferController::class, 'transferToken']);

    // 链和代币信息
    Route::get('chains', [\Modules\Web3Wallet\Http\Controllers\Member\ChainController::class, 'index']);
    Route::get('chains/{chain}/tokens', [\Modules\Web3Wallet\Http\Controllers\Member\ChainController::class, 'tokens']);
});
