<?php

namespace Modules\Web3Wallet\Http\Controllers\Admin;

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

    public function index(Request $request): JsonResponse
    {
        $query = Wallet::with(['balances.chain', 'balances.token'])
            ->orderBy('created_at', 'desc');

        if ($request->has('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->has('user_id')) {
            $query->forUser($request->input('user_id'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->has('address')) {
            $query->where('address', 'like', '%' . $request->input('address') . '%');
        }

        $wallets = $query->paginate($request->input('per_page', 20));

        return response()->json(['success' => true, 'data' => $wallets]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:platform,user,hot,cold',
            'name' => 'nullable|string|max:100',
            'chain_id' => 'required|integer|exists:w3_chains,id',
            'user_id' => 'nullable|integer',
            'import_type' => 'nullable|string|in:private_key,mnemonic',
            'private_key' => 'required_if:import_type,private_key|string',
            'mnemonic' => 'required_if:import_type,mnemonic|string',
            'derivation_path' => 'nullable|string|max:100',
            'metadata' => 'nullable|array',
        ]);

        $chain = \Modules\Web3Wallet\Models\Chain::findOrFail($validated['chain_id']);

        try {
            $data = [
                'type' => $validated['type'],
                'name' => $validated['name'] ?? null,
                'user_id' => $validated['user_id'] ?? null,
                'metadata' => $validated['metadata'] ?? null,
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

    public function show(Wallet $wallet): JsonResponse
    {
        $wallet->load(['balances.chain', 'balances.token']);
        $summary = $this->balanceService->getWalletBalanceSummary($wallet);

        return response()->json([
            'success' => true,
            'data' => $wallet,
            'balance_summary' => $summary,
        ]);
    }

    public function update(Request $request, Wallet $wallet): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:100',
            'type' => 'string|in:platform,user,hot,cold',
            'is_active' => 'boolean',
            'metadata' => 'nullable|array',
        ]);

        $wallet->update($validated);

        return response()->json(['success' => true, 'data' => $wallet]);
    }

    public function destroy(Wallet $wallet): JsonResponse
    {
        $this->walletService->delete($wallet);

        return response()->json(['success' => true, 'message' => '删除成功']);
    }

    public function syncBalance(Request $request, Wallet $wallet): JsonResponse
    {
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
