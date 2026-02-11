<?php

namespace Modules\Web3Wallet\Http\Controllers\Member;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Web3Wallet\Models\Wallet;
use Modules\Web3Wallet\Services\BalanceService;
use Modules\Web3Wallet\Services\WalletService;
use Modules\Web3Wallet\Enums\WalletType;

class WalletController extends Controller
{
    protected WalletService $walletService;
    protected BalanceService $balanceService;

    public function __construct(WalletService $walletService, BalanceService $balanceService)
    {
        $this->walletService = $walletService;
        $this->balanceService = $balanceService;
    }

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
        $wallets = Wallet::forUser($userId)
            ->active()
            ->with(['balances.chain', 'balances.token'])
            ->get();

        return response()->json(['success' => true, 'data' => $wallets]);
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->isUserWalletEnabled()) {
            return response()->json(['success' => false, 'message' => '用户钱包功能未启用'], 403);
        }

        $validated = $request->validate([
            'chain_id' => 'required|integer|exists:w3_chains,id',
            'name' => 'nullable|string|max:100',
            'import_type' => 'nullable|string|in:private_key,mnemonic',
            'private_key' => 'required_if:import_type,private_key|string',
            'mnemonic' => 'required_if:import_type,mnemonic|string',
            'derivation_path' => 'nullable|string|max:100',
        ]);

        $userId = $request->user()->id;
        $chain = \Modules\Web3Wallet\Models\Chain::findOrFail($validated['chain_id']);

        try {
            $data = [
                'user_id' => $userId,
                'type' => WalletType::USER,
                'name' => $validated['name'] ?? null,
            ];

            if (isset($validated['import_type'])) {
                if ($validated['import_type'] === 'private_key') {
                    $wallet = $this->walletService->importByPrivateKey($chain, $validated['private_key'], $data);
                } else {
                    $data['derivation_path'] = $validated['derivation_path'] ?? null;
                    $wallet = $this->walletService->importByMnemonic($chain, $validated['mnemonic'], $data);
                }
            } else {
                $wallet = $this->walletService->create($chain, $data);
            }

            return response()->json(['success' => true, 'data' => $wallet], 201);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    public function show(Request $request, Wallet $wallet): JsonResponse
    {
        if (!$this->isUserWalletEnabled()) {
            return response()->json(['success' => false, 'message' => '用户钱包功能未启用'], 403);
        }

        $userId = $request->user()->id;

        if ($wallet->getUserId() !== $userId) {
            return response()->json(['success' => false, 'message' => '无权访问'], 403);
        }

        $wallet->load(['balances.chain', 'balances.token']);
        $summary = $this->balanceService->getWalletBalanceSummary($wallet);

        return response()->json([
            'success' => true,
            'data' => $wallet,
            'balance_summary' => $summary,
        ]);
    }

    public function syncBalance(Request $request, Wallet $wallet): JsonResponse
    {
        if (!$this->isUserWalletEnabled()) {
            return response()->json(['success' => false, 'message' => '用户钱包功能未启用'], 403);
        }

        $userId = $request->user()->id;

        if ($wallet->getUserId() !== $userId) {
            return response()->json(['success' => false, 'message' => '无权访问'], 403);
        }

        try {
            $balances = $this->balanceService->syncWalletAllChains($wallet);

            return response()->json([
                'success' => true,
                'message' => '同步成功',
                'data' => $balances,
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
}
