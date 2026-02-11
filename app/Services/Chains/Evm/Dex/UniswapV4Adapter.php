<?php

namespace Modules\Web3Wallet\Services\Chains\Evm\Dex;

use function gmp_cmp;
use function gmp_div;
use function gmp_init;
use function gmp_mul;
use function gmp_strval;

use Modules\Web3Wallet\Services\Chains\DataObjects\AddLiquidityRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\PositionData;
use Modules\Web3Wallet\Services\Chains\DataObjects\QuoteResult;
use Modules\Web3Wallet\Services\Chains\DataObjects\RemoveLiquidityRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\SwapRequest;
use Modules\Web3Wallet\Services\Chains\Evm\EvmContract;

/**
 * Uniswap V4 适配器
 *
 * V4 特性：
 * - Singleton 架构（所有池共享一个合约）
 * - Hooks 系统（可自定义池行为）
 * - Flash Accounting（闪电记账）
 * - 原生 ETH 支持
 * - 动态费率
 */
class UniswapV4Adapter extends AbstractDexAdapter
{
    protected string $poolManagerAddress;
    protected string $quoterAddress;
    protected string $positionManagerAddress;

    // V4 PoolManager ABI
    protected const POOL_MANAGER_ABI = [
        ['type' => 'function', 'name' => 'swap', 'inputs' => [
            ['type' => 'tuple', 'name' => 'key', 'components' => [
                ['type' => 'address', 'name' => 'currency0'],
                ['type' => 'address', 'name' => 'currency1'],
                ['type' => 'uint24', 'name' => 'fee'],
                ['type' => 'int24', 'name' => 'tickSpacing'],
                ['type' => 'address', 'name' => 'hooks'],
            ]],
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'bool', 'name' => 'zeroForOne'],
                ['type' => 'int256', 'name' => 'amountSpecified'],
                ['type' => 'uint160', 'name' => 'sqrtPriceLimitX96'],
            ]],
            ['type' => 'bytes', 'name' => 'hookData'],
        ], 'outputs' => [['type' => 'int256', 'name' => 'delta']]],
        ['type' => 'function', 'name' => 'modifyLiquidity', 'inputs' => [
            ['type' => 'tuple', 'name' => 'key', 'components' => [
                ['type' => 'address', 'name' => 'currency0'],
                ['type' => 'address', 'name' => 'currency1'],
                ['type' => 'uint24', 'name' => 'fee'],
                ['type' => 'int24', 'name' => 'tickSpacing'],
                ['type' => 'address', 'name' => 'hooks'],
            ]],
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'int24', 'name' => 'tickLower'],
                ['type' => 'int24', 'name' => 'tickUpper'],
                ['type' => 'int256', 'name' => 'liquidityDelta'],
                ['type' => 'bytes32', 'name' => 'salt'],
            ]],
            ['type' => 'bytes', 'name' => 'hookData'],
        ], 'outputs' => [['type' => 'int256', 'name' => 'delta0'], ['type' => 'int256', 'name' => 'delta1']]],
        ['type' => 'function', 'name' => 'getSlot0', 'inputs' => [
            ['type' => 'bytes32', 'name' => 'poolId'],
        ], 'outputs' => [
            ['type' => 'uint160', 'name' => 'sqrtPriceX96'],
            ['type' => 'int24', 'name' => 'tick'],
            ['type' => 'uint24', 'name' => 'protocolFee'],
            ['type' => 'uint24', 'name' => 'lpFee'],
        ]],
        ['type' => 'function', 'name' => 'getLiquidity', 'inputs' => [
            ['type' => 'bytes32', 'name' => 'poolId'],
        ], 'outputs' => [['type' => 'uint128', 'name' => 'liquidity']]],
    ];

    // V4 Quoter ABI
    protected const QUOTER_ABI = [
        ['type' => 'function', 'name' => 'quoteExactInputSingle', 'inputs' => [
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'tuple', 'name' => 'poolKey', 'components' => [
                    ['type' => 'address', 'name' => 'currency0'],
                    ['type' => 'address', 'name' => 'currency1'],
                    ['type' => 'uint24', 'name' => 'fee'],
                    ['type' => 'int24', 'name' => 'tickSpacing'],
                    ['type' => 'address', 'name' => 'hooks'],
                ]],
                ['type' => 'bool', 'name' => 'zeroForOne'],
                ['type' => 'uint128', 'name' => 'exactAmount'],
                ['type' => 'uint160', 'name' => 'sqrtPriceLimitX96'],
                ['type' => 'bytes', 'name' => 'hookData'],
            ]],
        ], 'outputs' => [
            ['type' => 'int128[]', 'name' => 'deltaAmounts'],
            ['type' => 'uint160', 'name' => 'sqrtPriceX96After'],
            ['type' => 'uint32', 'name' => 'initializedTicksCrossed'],
        ]],
    ];

    // V4 PositionManager ABI
    protected const POSITION_MANAGER_ABI = [
        ['type' => 'function', 'name' => 'mint', 'inputs' => [
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'tuple', 'name' => 'poolKey', 'components' => [
                    ['type' => 'address', 'name' => 'currency0'],
                    ['type' => 'address', 'name' => 'currency1'],
                    ['type' => 'uint24', 'name' => 'fee'],
                    ['type' => 'int24', 'name' => 'tickSpacing'],
                    ['type' => 'address', 'name' => 'hooks'],
                ]],
                ['type' => 'int24', 'name' => 'tickLower'],
                ['type' => 'int24', 'name' => 'tickUpper'],
                ['type' => 'uint256', 'name' => 'liquidity'],
                ['type' => 'uint256', 'name' => 'amount0Max'],
                ['type' => 'uint256', 'name' => 'amount1Max'],
                ['type' => 'address', 'name' => 'owner'],
                ['type' => 'bytes', 'name' => 'hookData'],
            ]],
        ], 'outputs' => [
            ['type' => 'uint256', 'name' => 'tokenId'],
            ['type' => 'uint128', 'name' => 'liquidity'],
            ['type' => 'uint256', 'name' => 'amount0'],
            ['type' => 'uint256', 'name' => 'amount1'],
        ]],
        ['type' => 'function', 'name' => 'burn', 'inputs' => [
            ['type' => 'uint256', 'name' => 'tokenId'],
            ['type' => 'uint256', 'name' => 'amount0Min'],
            ['type' => 'uint256', 'name' => 'amount1Min'],
            ['type' => 'bytes', 'name' => 'hookData'],
        ], 'outputs' => [['type' => 'uint256', 'name' => 'amount0'], ['type' => 'uint256', 'name' => 'amount1']]],
        ['type' => 'function', 'name' => 'positions', 'inputs' => [['type' => 'uint256', 'name' => 'tokenId']], 'outputs' => [
            ['type' => 'bytes32', 'name' => 'poolId'],
            ['type' => 'int24', 'name' => 'tickLower'],
            ['type' => 'int24', 'name' => 'tickUpper'],
            ['type' => 'uint128', 'name' => 'liquidity'],
            ['type' => 'uint256', 'name' => 'feeGrowthInside0LastX128'],
            ['type' => 'uint256', 'name' => 'feeGrowthInside1LastX128'],
            ['type' => 'uint128', 'name' => 'tokensOwed0'],
            ['type' => 'uint128', 'name' => 'tokensOwed1'],
        ]],
        ['type' => 'function', 'name' => 'balanceOf', 'inputs' => [['type' => 'address', 'name' => 'owner']], 'outputs' => [['type' => 'uint256']]],
        ['type' => 'function', 'name' => 'tokenOfOwnerByIndex', 'inputs' => [['type' => 'address', 'name' => 'owner'], ['type' => 'uint256', 'name' => 'index']], 'outputs' => [['type' => 'uint256']]],
    ];

    // SwapRouter ABI (用于实际交易)
    protected const SWAP_ROUTER_ABI = [
        ['type' => 'function', 'name' => 'swap', 'inputs' => [
            ['type' => 'tuple', 'name' => 'key', 'components' => [
                ['type' => 'address', 'name' => 'currency0'],
                ['type' => 'address', 'name' => 'currency1'],
                ['type' => 'uint24', 'name' => 'fee'],
                ['type' => 'int24', 'name' => 'tickSpacing'],
                ['type' => 'address', 'name' => 'hooks'],
            ]],
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'bool', 'name' => 'zeroForOne'],
                ['type' => 'int256', 'name' => 'amountSpecified'],
                ['type' => 'uint160', 'name' => 'sqrtPriceLimitX96'],
            ]],
            ['type' => 'uint256', 'name' => 'deadline'],
            ['type' => 'uint256', 'name' => 'amountLimit'],
            ['type' => 'bytes', 'name' => 'hookData'],
        ], 'outputs' => [['type' => 'int256', 'name' => 'delta']]],
    ];

    // 默认合约地址（V4 目前主要在测试网）
    protected const DEFAULT_ADDRESSES = [
        1 => [ // Ethereum Mainnet (预留)
            'poolManager' => '0x0000000000000000000000000000000000000000',
            'router' => '0x0000000000000000000000000000000000000000',
            'quoter' => '0x0000000000000000000000000000000000000000',
            'positionManager' => '0x0000000000000000000000000000000000000000',
            'weth' => '0xC02aaA39b223FE8D0A0e5C4F27eAD9083C756Cc2',
        ],
        11155111 => [ // Sepolia Testnet
            'poolManager' => '0x8C4BcBE6b9eF47855f97E675296FA3F6fafa5F1A',
            'router' => '0x0000000000000000000000000000000000000000', // 需要部署
            'quoter' => '0x0000000000000000000000000000000000000000', // 需要部署
            'positionManager' => '0x0000000000000000000000000000000000000000', // 需要部署
            'weth' => '0x7b79995e5f793A07Bc00c21412e50Ecae098E7f9',
        ],
    ];

    // 常用 tick spacing
    public const TICK_SPACINGS = [
        100 => 1,    // 0.01% fee
        500 => 10,   // 0.05% fee
        3000 => 60,  // 0.3% fee
        10000 => 200, // 1% fee
    ];

    protected function initializeAddresses(): void
    {
        $chainId = $this->adapter->getChainId();
        $defaults = static::DEFAULT_ADDRESSES[$chainId] ?? static::DEFAULT_ADDRESSES[1];

        $this->poolManagerAddress = $this->config['poolManager'] ?? $defaults['poolManager'];
        $this->routerAddress = $this->config['router'] ?? $defaults['router'];
        $this->quoterAddress = $this->config['quoter'] ?? $defaults['quoter'];
        $this->positionManagerAddress = $this->config['positionManager'] ?? $defaults['positionManager'];
        $this->factoryAddress = $this->poolManagerAddress; // V4 没有独立 factory
        $this->wethAddress = $this->config['weth'] ?? $defaults['weth'];
    }

    public function getName(): string
    {
        return 'Uniswap';
    }

    public function getVersion(): string
    {
        return 'V4';
    }

    /**
     * 检查 V4 是否可用
     */
    public function isAvailable(): bool
    {
        return $this->poolManagerAddress !== '0x0000000000000000000000000000000000000000';
    }

    public function getPrice(string $tokenIn, string $tokenOut, string $amountIn): QuoteResult
    {
        return $this->getQuoteInternal($tokenIn, $tokenOut, $amountIn);
    }

    public function getQuote(string $tokenIn, string $tokenOut, string $amountIn, ?int $slippageBps = null): QuoteResult
    {
        $quote = $this->getQuoteInternal($tokenIn, $tokenOut, $amountIn);

        if ($slippageBps !== null) {
            $amountOutMin = $this->applySlippage($quote->amountOut, $slippageBps);
            return new QuoteResult(
                amountIn: $quote->amountIn,
                amountOut: $quote->amountOut,
                price: $quote->price,
                priceImpact: $quote->priceImpact,
                route: $quote->route,
                fee: $quote->fee,
                extra: array_merge($quote->extra, ['amountOutMin' => $amountOutMin]),
            );
        }

        return $quote;
    }

    protected function getQuoteInternal(string $tokenIn, string $tokenOut, string $amountIn): QuoteResult
    {
        if (!$this->isAvailable()) {
            throw new \RuntimeException('Uniswap V4 is not available on this chain');
        }

        $currency0 = $this->normalizeToken($tokenIn);
        $currency1 = $this->normalizeToken($tokenOut);
        $zeroForOne = strtolower($currency0) < strtolower($currency1);

        if (!$zeroForOne) {
            [$currency0, $currency1] = [$currency1, $currency0];
        }

        // 尝试不同费率
        $bestQuote = null;
        $bestFee = null;
        $bestTickSpacing = null;

        foreach (self::TICK_SPACINGS as $fee => $tickSpacing) {
            try {
                $poolKey = $this->buildPoolKey($currency0, $currency1, $fee, $tickSpacing);
                $poolId = $this->computePoolId($poolKey);

                // 检查池是否存在
                $poolManager = new EvmContract($this->adapter, $this->poolManagerAddress, self::POOL_MANAGER_ABI);
                $liquidity = $poolManager->call('getLiquidity', [$poolId]);

                if ($liquidity === '0') {
                    continue;
                }

                // 使用 Quoter 获取报价
                if ($this->quoterAddress !== '0x0000000000000000000000000000000000000000') {
                    $quoter = new EvmContract($this->adapter, $this->quoterAddress, self::QUOTER_ABI);
                    $result = $quoter->call('quoteExactInputSingle', [[
                        'poolKey' => $poolKey,
                        'zeroForOne' => $zeroForOne,
                        'exactAmount' => $amountIn,
                        'sqrtPriceLimitX96' => '0',
                        'hookData' => '0x',
                    ]]);

                    $deltaAmounts = $result[0];
                    $amountOut = abs((int) ($zeroForOne ? $deltaAmounts[1] : $deltaAmounts[0]));
                    $amountOut = (string) $amountOut;

                    if ($bestQuote === null || gmp_cmp(gmp_init($amountOut), gmp_init($bestQuote)) > 0) {
                        $bestQuote = $amountOut;
                        $bestFee = $fee;
                        $bestTickSpacing = $tickSpacing;
                    }
                }
            } catch (\Exception $e) {
                continue;
            }
        }

        if ($bestQuote === null) {
            throw new \RuntimeException("No V4 liquidity pool found for {$tokenIn} -> {$tokenOut}");
        }

        $price = gmp_cmp(gmp_init($amountIn), 0) > 0
            ? bcdiv($bestQuote, $amountIn, 18)
            : '0';

        return new QuoteResult(
            amountIn: $amountIn,
            amountOut: $bestQuote,
            price: $price,
            priceImpact: '0', // V4 价格影响计算更复杂
            route: [$this->normalizeToken($tokenIn), $this->normalizeToken($tokenOut)],
            fee: bcdiv((string) $bestFee, '10000', 4),
            extra: [
                'dex' => $this->getName(),
                'version' => $this->getVersion(),
                'feeTier' => $bestFee,
                'tickSpacing' => $bestTickSpacing,
                'hooks' => '0x0000000000000000000000000000000000000000',
            ],
        );
    }

    public function swap(SwapRequest $request): string
    {
        if (!$this->isAvailable()) {
            throw new \RuntimeException('Uniswap V4 is not available on this chain');
        }

        $signer = new \Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer($request->privateKey);
        $from = $signer->getAddress();
        $recipient = $request->recipient ?? $from;
        $deadline = $this->getDeadline($request->deadline);

        $tokenInIsNative = $this->isNativeToken($request->tokenIn);
        $currency0 = $this->normalizeToken($request->tokenIn);
        $currency1 = $this->normalizeToken($request->tokenOut);
        $zeroForOne = strtolower($currency0) < strtolower($currency1);

        if (!$zeroForOne) {
            [$currency0, $currency1] = [$currency1, $currency0];
        }

        // 获取最佳费率
        $quote = $this->getQuoteInternal($request->tokenIn, $request->tokenOut, $request->amountIn);
        $feeTier = $quote->extra['feeTier'] ?? 3000;
        $tickSpacing = $quote->extra['tickSpacing'] ?? 60;
        $hooks = $quote->extra['hooks'] ?? '0x0000000000000000000000000000000000000000';

        // 计算最小输出
        $amountOutMin = $request->amountOutMin;
        if ($request->slippageBps !== null && $amountOutMin === '0') {
            $amountOutMin = $this->applySlippage($quote->amountOut, $request->slippageBps);
        }

        // 授权代币
        if (!$tokenInIsNative) {
            $this->ensureApproval($request->privateKey, $request->tokenIn, $this->routerAddress, $request->amountIn);
        }

        $poolKey = $this->buildPoolKey($currency0, $currency1, $feeTier, $tickSpacing, $hooks);

        $router = new EvmContract($this->adapter, $this->routerAddress, self::SWAP_ROUTER_ABI);

        $swapParams = [
            'zeroForOne' => $zeroForOne,
            'amountSpecified' => $request->amountIn,
            'sqrtPriceLimitX96' => '0',
        ];

        $options = $request->options;
        if ($tokenInIsNative) {
            $options['value'] = $request->amountIn;
        }

        return $router->execute(
            $request->privateKey,
            'swap',
            [$poolKey, $swapParams, $deadline, $amountOutMin, '0x'],
            $options
        );
    }

    public function addLiquidity(AddLiquidityRequest $request): string
    {
        if (!$this->isAvailable()) {
            throw new \RuntimeException('Uniswap V4 is not available on this chain');
        }

        $signer = new \Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer($request->privateKey);
        $recipient = $request->recipient ?? $signer->getAddress();

        $currency0 = $this->normalizeToken($request->tokenA);
        $currency1 = $this->normalizeToken($request->tokenB);
        $amount0 = $request->amountA;
        $amount1 = $request->amountB;

        if (strtolower($currency0) > strtolower($currency1)) {
            [$currency0, $currency1] = [$currency1, $currency0];
            [$amount0, $amount1] = [$amount1, $amount0];
        }

        $feeTier = $request->options['feeTier'] ?? 3000;
        $tickSpacing = self::TICK_SPACINGS[$feeTier] ?? 60;
        $tickLower = $request->options['tickLower'] ?? -887220;
        $tickUpper = $request->options['tickUpper'] ?? 887220;
        $hooks = $request->options['hooks'] ?? '0x0000000000000000000000000000000000000000';

        // 授权代币
        if (!$this->isNativeToken($request->tokenA)) {
            $this->ensureApproval($request->privateKey, $request->tokenA, $this->positionManagerAddress, $request->amountA);
        }
        if (!$this->isNativeToken($request->tokenB)) {
            $this->ensureApproval($request->privateKey, $request->tokenB, $this->positionManagerAddress, $request->amountB);
        }

        $poolKey = $this->buildPoolKey($currency0, $currency1, $feeTier, $tickSpacing, $hooks);

        $positionManager = new EvmContract($this->adapter, $this->positionManagerAddress, self::POSITION_MANAGER_ABI);

        $params = [
            'poolKey' => $poolKey,
            'tickLower' => $tickLower,
            'tickUpper' => $tickUpper,
            'liquidity' => $request->options['liquidity'] ?? '0', // 需要计算
            'amount0Max' => $amount0,
            'amount1Max' => $amount1,
            'owner' => $recipient,
            'hookData' => '0x',
        ];

        $options = $request->options;
        if ($this->isNativeToken($request->tokenA)) {
            $options['value'] = $request->amountA;
        } elseif ($this->isNativeToken($request->tokenB)) {
            $options['value'] = $request->amountB;
        }

        return $positionManager->execute($request->privateKey, 'mint', [$params], $options);
    }

    public function removeLiquidity(RemoveLiquidityRequest $request): string
    {
        if (!$this->isAvailable()) {
            throw new \RuntimeException('Uniswap V4 is not available on this chain');
        }

        $tokenId = $request->liquidity; // V4 中使用 tokenId

        $positionManager = new EvmContract($this->adapter, $this->positionManagerAddress, self::POSITION_MANAGER_ABI);

        return $positionManager->execute(
            $request->privateKey,
            'burn',
            [$tokenId, $request->amountAMin, $request->amountBMin, '0x'],
            $request->options
        );
    }

    public function getPositions(string $owner): array
    {
        if (!$this->isAvailable()) {
            return [];
        }

        $positionManager = new EvmContract($this->adapter, $this->positionManagerAddress, self::POSITION_MANAGER_ABI);

        try {
            $balance = (int) $positionManager->call('balanceOf', [$owner]);
            $positions = [];

            for ($i = 0; $i < $balance; $i++) {
                $tokenId = (string) $positionManager->call('tokenOfOwnerByIndex', [$owner, $i]);
                $position = $this->getPosition($tokenId);
                if ($position !== null) {
                    $positions[] = $position;
                }
            }

            return $positions;
        } catch (\Exception $e) {
            return [];
        }
    }

    public function getPosition(string $positionId): ?PositionData
    {
        if (!$this->isAvailable()) {
            return null;
        }

        try {
            $positionManager = new EvmContract($this->adapter, $this->positionManagerAddress, self::POSITION_MANAGER_ABI);
            $position = $positionManager->call('positions', [$positionId]);

            $liquidity = (string) $position[3];
            if ($liquidity === '0') {
                return null;
            }

            return new PositionData(
                id: $positionId,
                tokenA: '', // 需要从 poolId 解析
                tokenB: '',
                liquidity: $liquidity,
                amountA: (string) $position[6], // tokensOwed0
                amountB: (string) $position[7], // tokensOwed1
                tickLower: (int) $position[1],
                tickUpper: (int) $position[2],
                extra: [
                    'version' => 'V4',
                    'tokenId' => $positionId,
                    'poolId' => $position[0],
                ],
            );
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * 构建 PoolKey
     */
    protected function buildPoolKey(
        string $currency0,
        string $currency1,
        int $fee,
        int $tickSpacing,
        string $hooks = '0x0000000000000000000000000000000000000000'
    ): array {
        return [
            'currency0' => $currency0,
            'currency1' => $currency1,
            'fee' => $fee,
            'tickSpacing' => $tickSpacing,
            'hooks' => $hooks,
        ];
    }

    /**
     * 计算 PoolId
     */
    protected function computePoolId(array $poolKey): string
    {
        $packed = pack(
            'H40H40H6H6H40',
            substr($poolKey['currency0'], 2),
            substr($poolKey['currency1'], 2),
            str_pad(dechex($poolKey['fee']), 6, '0', STR_PAD_LEFT),
            str_pad(dechex($poolKey['tickSpacing']), 6, '0', STR_PAD_LEFT),
            substr($poolKey['hooks'], 2)
        );

        return '0x' . hash('sha256', $packed);
    }

    /**
     * 获取 PoolManager 地址
     */
    public function getPoolManagerAddress(): string
    {
        return $this->poolManagerAddress;
    }

    /**
     * 获取 Quoter 地址
     */
    public function getQuoterAddress(): string
    {
        return $this->quoterAddress;
    }

    /**
     * 获取 Position Manager 地址
     */
    public function getPositionManagerAddress(): string
    {
        return $this->positionManagerAddress;
    }
}
