<?php

namespace Modules\Web3Wallet\Http\Controllers\Member;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Web3Wallet\Models\Transaction;
use Modules\Web3Wallet\Models\Wallet;

class TransactionController extends Controller
{
    protected function isUserWalletEnabled(): bool
    {
        return !empty(config('web3wallet.user_model'));
    }

    public function index(Request $request): JsonResponse
    {
        if (!$this->isUserWalletEnabled()) {
            return response()->json(['success' => false, 'message' => '用户钱包功能未启用'], 403);
        }

        $userId = $request->user()->id;

        // 获取用户的所有钱包ID
        $walletIds = Wallet::forUser($userId)->pluck('id');

        $query = Transaction::whereIn('wallet_id', $walletIds)
            ->with(['wallet', 'chain', 'token'])
            ->orderBy('created_at', 'desc');

        if ($request->has('wallet_id')) {
            $walletId = $request->input('wallet_id');
            if (!$walletIds->contains($walletId)) {
                return response()->json(['success' => false, 'message' => '无权访问'], 403);
            }
            $query->where('wallet_id', $walletId);
        }

        if ($request->has('chain_id')) {
            $query->where('chain_id', $request->input('chain_id'));
        }

        if ($request->has('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        $transactions = $query->paginate($request->input('per_page', 20));

        return response()->json(['success' => true, 'data' => $transactions]);
    }

    public function show(Request $request, Transaction $transaction): JsonResponse
    {
        if (!$this->isUserWalletEnabled()) {
            return response()->json(['success' => false, 'message' => '用户钱包功能未启用'], 403);
        }

        $userId = $request->user()->id;

        // 验证交易属于用户的钱包
        $walletIds = Wallet::forUser($userId)->pluck('id');
        if (!$walletIds->contains($transaction->wallet_id)) {
            return response()->json(['success' => false, 'message' => '无权访问'], 403);
        }

        $transaction->load(['wallet', 'chain', 'token', 'swap']);

        return response()->json(['success' => true, 'data' => $transaction]);
    }
}
