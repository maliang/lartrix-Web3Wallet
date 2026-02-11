<?php

namespace Modules\Web3Wallet\Services\Chains\Contracts;

use Modules\Web3Wallet\Services\Chains\DataObjects\AddLiquidityRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\PositionData;
use Modules\Web3Wallet\Services\Chains\DataObjects\QuoteResult;
use Modules\Web3Wallet\Services\Chains\DataObjects\RemoveLiquidityRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\SwapRequest;

interface DexAdapterInterface
{
    /**
     * 获取价格
     */
    public function getPrice(string $tokenIn, string $tokenOut, string $amountIn): QuoteResult;

    /**
     * 获取报价（含滑点计算）
     */
    public function getQuote(string $tokenIn, string $tokenOut, string $amountIn, ?int $slippageBps = null): QuoteResult;

    /**
     * 执行 Swap
     */
    public function swap(SwapRequest $request): string;

    /**
     * 添加流动性
     */
    public function addLiquidity(AddLiquidityRequest $request): string;

    /**
     * 移除流动性
     */
    public function removeLiquidity(RemoveLiquidityRequest $request): string;

    /**
     * 获取用户所有仓位
     */
    public function getPositions(string $owner): array;

    /**
     * 获取单个仓位详情
     */
    public function getPosition(string $positionId): ?PositionData;

    /**
     * 获取 Router 合约地址
     */
    public function getRouterAddress(): string;

    /**
     * 获取 Factory 合约地址
     */
    public function getFactoryAddress(): string;
}
