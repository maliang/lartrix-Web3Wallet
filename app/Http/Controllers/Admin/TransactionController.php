<?php

namespace Modules\Web3Wallet\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Web3Wallet\Models\Transaction;
use Modules\Web3Wallet\Services\TransactionService;

class TransactionController extends Controller
{
    protected TransactionService $transactionService;

    public function __construct(TransactionService $transactionService)
    {
        $this->transactionService = $transactionService;
    }

    public function index(Request $request): JsonResponse
    {
        $query = Transaction::with(['wallet', 'chain', 'token'])
            ->orderBy('created_at', 'desc');

        if ($request->has('wallet_id')) {
            $query->where('wallet_id', $request->input('wallet_id'));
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

        if ($request->has('tx_hash')) {
            $query->where('tx_hash', 'like', '%' . $request->input('tx_hash') . '%');
        }

        if ($request->has('from_address')) {
            $query->where('from_address', 'like', '%' . $request->input('from_address') . '%');
        }

        if ($request->has('to_address')) {
            $query->where('to_address', 'like', '%' . $request->input('to_address') . '%');
        }

        $transactions = $query->paginate($request->input('per_page', 20));

        return response()->json(['success' => true, 'data' => $transactions]);
    }

    public function show(Transaction $transaction): JsonResponse
    {
        $transaction->load(['wallet', 'chain', 'token', 'swap']);

        return response()->json(['success' => true, 'data' => $transaction]);
    }

    public function checkStatus(Transaction $transaction): JsonResponse
    {
        try {
            $transaction = $this->transactionService->checkTransactionStatus($transaction);

            return response()->json([
                'success' => true,
                'data' => $transaction,
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
}
