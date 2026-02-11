<?php

namespace Modules\Web3Wallet\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Enums\ChainType;

class ChainController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Chain::query()->orderBy('sort')->orderBy('id');

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->has('type')) {
            $query->where('type', $request->input('type'));
        }

        $chains = $request->boolean('all') ? $query->get() : $query->paginate($request->input('per_page', 20));

        return response()->json(['success' => true, 'data' => $chains]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'slug' => 'required|string|max:50|unique:w3_chains,slug',
            'name' => 'required|string|max:100',
            'type' => 'required|string|in:evm,tron,solana',
            'chain_id' => 'required|integer|min:0',
            'symbol' => 'required|string|max:20',
            'decimals' => 'required|integer|min:0|max:18',
            'rpc_url' => 'required|string|max:500',
            'rpc_url_backup' => 'nullable|string|max:500',
            'explorer_url' => 'nullable|string|max:255',
            'explorer_api_url' => 'nullable|string|max:255',
            'explorer_api_key' => 'nullable|string|max:255',
            'icon' => 'nullable|string|max:255',
            'is_testnet' => 'boolean',
            'is_active' => 'boolean',
            'sort' => 'integer|min:0',
        ]);

        $chain = Chain::create($validated);

        return response()->json(['success' => true, 'data' => $chain], 201);
    }

    public function show(Chain $chain): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $chain]);
    }

    public function update(Request $request, Chain $chain): JsonResponse
    {
        $validated = $request->validate([
            'slug' => 'string|max:50|unique:w3_chains,slug,' . $chain->id,
            'name' => 'string|max:100',
            'type' => 'string|in:evm,tron,solana',
            'chain_id' => 'integer|min:0',
            'symbol' => 'string|max:20',
            'decimals' => 'integer|min:0|max:18',
            'rpc_url' => 'string|max:500',
            'rpc_url_backup' => 'nullable|string|max:500',
            'explorer_url' => 'nullable|string|max:255',
            'explorer_api_url' => 'nullable|string|max:255',
            'explorer_api_key' => 'nullable|string|max:255',
            'icon' => 'nullable|string|max:255',
            'is_testnet' => 'boolean',
            'is_active' => 'boolean',
            'sort' => 'integer|min:0',
        ]);

        $chain->update($validated);

        return response()->json(['success' => true, 'data' => $chain]);
    }

    public function destroy(Chain $chain): JsonResponse
    {
        $chain->delete();

        return response()->json(['success' => true, 'message' => '删除成功']);
    }
}
