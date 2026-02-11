<?php

namespace Modules\Web3Wallet\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Models\Token;
use Modules\Web3Wallet\Models\Wallet;
use Modules\Web3Wallet\Services\TransactionService;

class TransferController extends Controller
{
    protected TransactionService $transactionService;

    public function __construct(TransactionService $transactionService)
    {
        $this->transactionService = $transactionService;
    }

    public function transfer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'wallet_id' => 'required|integer|exists:w3_wallets,id',
            'chain_id' => 'required|integer|exists:w3_chains,id',
            'to_address' => 'required|string|max:100',
            'amount' => 'required|string',
            'gas_price' => 'nullable|string',
            'metadata' => 'nullable|array',
        ]);

        $wallet = Wallet::findOrFail($validated['wallet_id']);
        $chain = Chain::findOrFail($validated['chain_id']);

        try {
            $transaction = $this->transactionService->transfer(
                $wallet,
                $chain,
                $validated['to_address'],
                $validated['amount'],
                [
                    'gas_price' => $validated['gas_price'] ?? null,
                    'metadata' => $validated['metadata'] ?? null,
                ]
            );

            return response()->json([
                'success' => true,
                'data' => $transaction,
                'message' => '交易已提交',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    public function transferToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'wallet_id' => 'required|integer|exists:w3_wallets,id',
            'chain_id' => 'required|integer|exists:w3_chains,id',
            'token_id' => 'required|integer|exists:w3_tokens,id',
            'to_address' => 'required|string|max:100',
            'amount' => 'required|string',
            'gas_price' => 'nullable|string',
            'metadata' => 'nullable|array',
        ]);

        $wallet = Wallet::findOrFail($validated['wallet_id']);
        $chain = Chain::findOrFail($validated['chain_id']);
        $token = Token::findOrFail($validated['token_id']);

        // 验证代币属于该链
        if ($token->chain_id !== $chain->id) {
            return response()->json(['success' => false, 'message' => '代币不属于该链'], 400);
        }

        try {
            $transaction = $this->transactionService->transferToken(
                $wallet,
                $chain,
                $token,
                $validated['to_address'],
                $validated['amount'],
                [
                    'gas_price' => $validated['gas_price'] ?? null,
                    'metadata' => $validated['metadata'] ?? null,
                ]
            );

            return response()->json([
                'success' => true,
                'data' => $transaction,
                'message' => '交易已提交',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }
}
