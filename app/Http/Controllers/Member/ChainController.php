<?php

namespace Modules\Web3Wallet\Http\Controllers\Member;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Models\Token;

class ChainController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $chains = Chain::active()
            ->mainnet()
            ->orderBy('sort')
            ->get(['id', 'slug', 'name', 'type', 'chain_id', 'symbol', 'decimals', 'explorer_url', 'icon']);

        return response()->json(['success' => true, 'data' => $chains]);
    }

    public function tokens(Request $request, Chain $chain): JsonResponse
    {
        $tokens = Token::onChain($chain->id)
            ->active()
            ->orderBy('sort')
            ->get(['id', 'chain_id', 'contract_address', 'symbol', 'name', 'decimals', 'icon', 'is_native']);

        return response()->json(['success' => true, 'data' => $tokens]);
    }
}
