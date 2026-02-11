<?php

namespace Modules\Web3Wallet\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Web3Wallet\Models\Token;

class TokenController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Token::with('chain')->orderBy('sort')->orderBy('id');

        if ($request->has('chain_id')) {
            $query->where('chain_id', $request->input('chain_id'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->has('symbol')) {
            $query->where('symbol', 'like', '%' . $request->input('symbol') . '%');
        }

        $tokens = $request->boolean('all') ? $query->get() : $query->paginate($request->input('per_page', 20));

        return response()->json(['success' => true, 'data' => $tokens]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'chain_id' => 'required|integer|exists:w3_chains,id',
            'contract_address' => 'required|string|max:100',
            'symbol' => 'required|string|max:50',
            'name' => 'required|string|max:100',
            'decimals' => 'required|integer|min:0|max:18',
            'icon' => 'nullable|string|max:255',
            'price_usd' => 'nullable|numeric|min:0',
            'is_native' => 'boolean',
            'is_active' => 'boolean',
            'sort' => 'integer|min:0',
        ]);

        // 检查是否已存在
        $exists = Token::where('chain_id', $validated['chain_id'])
            ->where('contract_address', $validated['contract_address'])
            ->exists();

        if ($exists) {
            return response()->json(['success' => false, 'message' => '该代币已存在'], 400);
        }

        $token = Token::create($validated);

        return response()->json(['success' => true, 'data' => $token], 201);
    }

    public function show(Token $token): JsonResponse
    {
        $token->load('chain');

        return response()->json(['success' => true, 'data' => $token]);
    }

    public function update(Request $request, Token $token): JsonResponse
    {
        $validated = $request->validate([
            'symbol' => 'string|max:50',
            'name' => 'string|max:100',
            'decimals' => 'integer|min:0|max:18',
            'icon' => 'nullable|string|max:255',
            'price_usd' => 'nullable|numeric|min:0',
            'is_native' => 'boolean',
            'is_active' => 'boolean',
            'sort' => 'integer|min:0',
        ]);

        $token->update($validated);

        return response()->json(['success' => true, 'data' => $token]);
    }

    public function destroy(Token $token): JsonResponse
    {
        $token->delete();

        return response()->json(['success' => true, 'message' => '删除成功']);
    }
}
