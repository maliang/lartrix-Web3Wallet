<?php

namespace Modules\Web3Wallet\Services\Chains\Evm\Dex;

use function gmp_cmp;
use function gmp_div;
use function gmp_init;
use function gmp_mul;
use function gmp_pow;
use function gmp_strval;

use Modules\Web3Wallet\Services\Chains\DataObjects\AddLiquidityRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\PositionData;
use Modules\Web3Wallet\Services\Chains\DataObjects\QuoteResult;
use Modules\Web3Wallet\Services\Chains\DataObjects\RemoveLiquidityRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\SwapRequest;
use Modules\Web3Wallet\Services\Chains\Evm\EvmContract;

/**
 * Uniswap V3 适配器
 *
 * 支持集中流动性、多费率池
 */
class UniswapV3Adapter extends AbstractDexAdapter
{
    protected string $quoterAddress;
    protected string $positionManagerAddress;

    // 费率等级（以 bps 为单位）
    public const FEE_TIERS = [100, 500, 3000, 10000]; // 0.01%, 0.05%, 0.3%, 1%

    // Uniswap V3 SwapRouter ABI
    protected const ROUTER_ABI = [
        ['type' => 'function', 'name' => 'exactInputSingle', 'inputs' => [
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'address', 'name' => 'tokenIn'],
                ['type' => 'address', 'name' => 'tokenOut'],
                ['type' => 'uint24', 'name' => 'fee'],
                ['type' => 'address', 'name' => 'recipient'],
                ['type' => 'uint256', 'name' => 'deadline'],
                ['type' => 'uint256', 'name' => 'amountIn'],
                ['type' => 'uint256', 'name' => 'amountOutMinimum'],
                ['type' => 'uint160', 'name' => 'sqrtPriceLimitX96'],
            ]],
        ], 'outputs' => [['type' => 'uint256', 'name' => 'amountOut']]],
        ['type' => 'function', 'name' => 'exactInput', 'inputs' => [
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'bytes', 'name' => 'path'],
                ['type' => 'address', 'name' => 'recipient'],
                ['type' => 'uint256', 'name' => 'deadline'],
                ['type' => 'uint256', 'name' => 'amountIn'],
                ['type' => 'uint256', 'name' => 'amountOutMinimum'],
            ]],
        ], 'outputs' => [['type' => 'uint256', 'name' => 'amountOut']]],
        ['type' => 'function', 'name' => 'exactOutputSingle', 'inputs' => [
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'address', 'name' => 'tokenIn'],
                ['type' => 'address', 'name' => 'tokenOut'],
                ['type' => 'uint24', 'name' => 'fee'],
                ['type' => 'address', 'name' => 'recipient'],
                ['type' => 'uint256', 'name' => 'deadline'],
                ['type' => 'uint256', 'name' => 'amountOut'],
                ['type' => 'uint256', 'name' => 'amountInMaximum'],
                ['type' => 'uint160', 'name' => 'sqrtPriceLimitX96'],
            ]],
        ], 'outputs' => [['type' => 'uint256', 'name' => 'amountIn']]],
    ];

    // Quoter V2 ABI
    protected const QUOTER_ABI = [
        ['type' => 'function', 'name' => 'quoteExactInputSingle', 'inputs' => [
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'address', 'name' => 'tokenIn'],
                ['type' => 'address', 'name' => 'tokenOut'],
                ['type' => 'uint256', 'name' => 'amountIn'],
                ['type' => 'uint24', 'name' => 'fee'],
                ['type' => 'uint160', 'name' => 'sqrtPriceLimitX96'],
            ]],
        ], 'outputs' => [
            ['type' => 'uint256', 'name' => 'amountOut'],
            ['type' => 'uint160', 'name' => 'sqrtPriceX96After'],
            ['type' => 'uint32', 'name' => 'initializedTicksCrossed'],
            ['type' => 'uint256', 'name' => 'gasEstimate'],
        ]],
    ];

    // Factory ABI
    protected const FACTORY_ABI = [
        ['type' => 'function', 'name' => 'getPool', 'inputs' => [
            ['type' => 'address', 'name' => 'tokenA'],
            ['type' => 'address', 'name' => 'tokenB'],
            ['type' => 'uint24', 'name' => 'fee'],
        ], 'outputs' => [['type' => 'address']]],
    ];

    // Pool ABI
    protected const POOL_ABI = [
        ['type' => 'function', 'name' => 'token0', 'inputs' => [], 'outputs' => [['type' => 'address']]],
        ['type' => 'function', 'name' => 'token1', 'inputs' => [], 'outputs' => [['type' => 'address']]],
        ['type' => 'function', 'name' => 'fee', 'inputs' => [], 'outputs' => [['type' => 'uint24']]],
        ['type' => 'function', 'name' => 'liquidity', 'inputs' => [], 'outputs' => [['type' => 'uint128']]],
        ['type' => 'function', 'name' => 'slot0', 'inputs' => [], 'outputs' => [
            ['type' => 'uint160', 'name' => 'sqrtPriceX96'],
            ['type' => 'int24', 'name' => 'tick'],
            ['type' => 'uint16', 'name' => 'observationIndex'],
            ['type' => 'uint16', 'name' => 'observationCardinality'],
            ['type' => 'uint16', 'name' => 'observationCardinalityNext'],
            ['type' => 'uint8', 'name' => 'feeProtocol'],
            ['type' => 'bool', 'name' => 'unlocked'],
        ]],
    ];

    // NonfungiblePositionManager ABI
    protected const POSITION_MANAGER_ABI = [
        ['type' => 'function', 'name' => 'positions', 'inputs' => [['type' => 'uint256', 'name' => 'tokenId']], 'outputs' => [
            ['type' => 'uint96', 'name' => 'nonce'],
            ['type' => 'address', 'name' => 'operator'],
            ['type' => 'address', 'name' => 'token0'],
            ['type' => 'address', 'name' => 'token1'],
            ['type' => 'uint24', 'name' => 'fee'],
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
        ['type' => 'function', 'name' => 'mint', 'inputs' => [
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'address', 'name' => 'token0'],
                ['type' => 'address', 'name' => 'token1'],
                ['type' => 'uint24', 'name' => 'fee'],
                ['type' => 'int24', 'name' => 'tickLower'],
                ['type' => 'int24', 'name' => 'tickUpper'],
                ['type' => 'uint256', 'name' => 'amount0Desired'],
                ['type' => 'uint256', 'name' => 'amount1Desired'],
                ['type' => 'uint256', 'name' => 'amount0Min'],
                ['type' => 'uint256', 'name' => 'amount1Min'],
                ['type' => 'address', 'name' => 'recipient'],
                ['type' => 'uint256', 'name' => 'deadline'],
            ]],
        ], 'outputs' => [
            ['type' => 'uint256', 'name' => 'tokenId'],
            ['type' => 'uint128', 'name' => 'liquidity'],
            ['type' => 'uint256', 'name' => 'amount0'],
            ['type' => 'uint256', 'name' => 'amount1'],
        ]],
        ['type' => 'function', 'name' => 'decreaseLiquidity', 'inputs' => [
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'uint256', 'name' => 'tokenId'],
                ['type' => 'uint128', 'name' => 'liquidity'],
                ['type' => 'uint256', 'name' => 'amount0Min'],
                ['type' => 'uint256', 'name' => 'amount1Min'],
                ['type' => 'uint256', 'name' => 'deadline'],
            ]],
        ], 'outputs' => [['type' => 'uint256', 'name' => 'amount0'], ['type' => 'uint256', 'name' => 'amount1']]],
        ['type' => 'function', 'name' => 'collect', 'inputs' => [
            ['type' => 'tuple', 'name' => 'params', 'components' => [
                ['type' => 'uint256', 'name' => 'tokenId'],
                ['type' => 'address', 'name' => 'recipient'],
                ['type' => 'uint128', 'name' => 'amount0Max'],
                ['type' => 'uint128', 'name' => 'amount1Max'],
            ]],
        ], 'outputs' => [['type' => 'uint256', 'name' => 'amount0'], ['type' => 'uint256', 'name' => 'amount1']]],
    ];

    // 默认合约地址
    protected const DEFAULT_ADDRESSES = [
        1 => [ // Ethereum Mainnet
            'router' => '0xE592427A0AEce92De3Edee1F18E0157C05861564',
            'factory' => '0x1F98431c8aD98523631AE4a59f267346ea31F984',
            'quoter' => '0x61fFE014bA17989E743c5F6cB21bF9697530B21e',
            'positionManager' => '0xC36442b4a4522E871399CD717aBDD847Ab11FE88',
            'weth' => '0xC02aaA39b223FE8D0A0e5C4F27eAD9083C756Cc2',
        ],
        11155111 => [ // Sepolia
            'router' => '0x3bFA4769FB09eefC5a80d6E87c3B9C650f7Ae48E',
            'factory' => '0x0227628f3F023bb0B980b67D528571c95c6DaC1c',
            'quoter' => '0xEd1f6473345F45b75F8179591dd5bA1888cf2FB3',
            'positionManager' => '0x1238536071E1c677A632429e3655c799b22cDA52',
            'weth' => '0x7b79995e5f793A07Bc00c21412e50Ecae098E7f9',
        ],
    ];

    protected function initializeAddresses(): void
    {
        $chainId = $this->adapter->getChainId();
        $defaults = static::DEFAULT_ADDRESSES[$chainId] ?? static::DEFAULT_ADDRESSES[1];

        $this->routerAddress = $this->config['router'] ?? $defaults['router'];
        $this->factoryAddress = $this->config['factory'] ?? $defaults['factory'];
        $this->quoterAddress = $this->config['quoter'] ?? $defaults['quoter'];
        $this->positionManagerAddress = $this->config['positionManager'] ?? $defaults['positionManager'];
        $this->wethAddress = $this->config['weth'] ?? $defaults['weth'];
    }

    public function getName(): string
    {
        return 'Uniswap';
    }

    public function getVersion(): string
    {
        return 'V3';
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
        $normalizedIn = $this->normalizeToken($tokenIn);
        $normalizedOut = $this->normalizeToken($tokenOut);

        // 找到最佳费率池
        $bestQuote = null;
        $bestFee = null;

        foreach (self::FEE_TIERS as $fee) {
            $poolAddress = $this->getPoolAddress($normalizedIn, $normalizedOut, $fee);
            if ($poolAddress === '0x0000000000000000000000000000000000000000') {
                continue;
            }

            try {
                $quoter = new EvmContract($this->adapter, $this->quoterAddress, self::QUOTER_ABI);
                $result = $quoter->call('quoteExactInputSingle', [[
                    'tokenIn' => $normalizedIn,
                    'tokenOut' => $normalizedOut,
                    'amountIn' => $amountIn,
                    'fee' => $fee,
                    'sqrtPriceLimitX96' => '0',
                ]]);

                $amountOut = (string) $result[0];

                if ($bestQuote === null || gmp_cmp(gmp_init($amountOut), gmp_init($bestQuote)) > 0) {
                    $bestQuote = $amountOut;
                    $bestFee = $fee;
                }
            } catch (\Exception $e) {
                continue;
            }
        }

        if ($bestQuote === null) {
            throw new \RuntimeException("No liquidity pool found for {$tokenIn} -> {$tokenOut}");
        }

        // 计算价格
        $price = gmp_cmp(gmp_init($amountIn), 0) > 0
            ? bcdiv($bestQuote, $amountIn, 18)
            : '0';

        // 计算价格影响（简化版）
        $priceImpact = $this->estimatePriceImpact($normalizedIn, $normalizedOut, $bestFee, $amountIn, $bestQuote);

        return new QuoteResult(
            amountIn: $amountIn,
            amountOut: $bestQuote,
            price: $price,
            priceImpact: $priceImpact,
            route: [$normalizedIn, $normalizedOut],
            fee: bcdiv((string) $bestFee, '10000', 4), // 转换为百分比
            extra: [
                'dex' => $this->getName(),
                'version' => $this->getVersion(),
                'feeTier' => $bestFee,
            ],
        );
    }

    public function swap(SwapRequest $request): string
    {
        $signer = new \Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer($request->privateKey);
        $from = $signer->getAddress();
        $recipient = $request->recipient ?? $from;
        $deadline = $this->getDeadline($request->deadline);

        $tokenInIsNative = $this->isNativeToken($request->tokenIn);
        $normalizedIn = $this->normalizeToken($request->tokenIn);
        $normalizedOut = $this->normalizeToken($request->tokenOut);

        // 获取最佳费率
        $quote = $this->getQuoteInternal($request->tokenIn, $request->tokenOut, $request->amountIn);
        $feeTier = $quote->extra['feeTier'] ?? 3000;

        // 计算最小输出
        $amountOutMin = $request->amountOutMin;
        if ($request->slippageBps !== null && $amountOutMin === '0') {
            $amountOutMin = $this->applySlippage($quote->amountOut, $request->slippageBps);
        }

        // 授权代币
        if (!$tokenInIsNative) {
            $this->ensureApproval($request->privateKey, $request->tokenIn, $this->routerAddress, $request->amountIn);
        }

        $router = new EvmContract($this->adapter, $this->routerAddress, self::ROUTER_ABI);

        $params = [
            'tokenIn' => $normalizedIn,
            'tokenOut' => $normalizedOut,
            'fee' => $feeTier,
            'recipient' => $recipient,
            'deadline' => $deadline,
            'amountIn' => $request->amountIn,
            'amountOutMinimum' => $amountOutMin,
            'sqrtPriceLimitX96' => '0',
        ];

        $options = $request->options;
        if ($tokenInIsNative) {
            $options['value'] = $request->amountIn;
        }

        return $router->execute($request->privateKey, 'exactInputSingle', [$params], $options);
    }

    public function addLiquidity(AddLiquidityRequest $request): string
    {
        $signer = new \Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer($request->privateKey);
        $from = $signer->getAddress();
        $recipient = $request->recipient ?? $from;
        $deadline = $this->getDeadline($request->deadline);

        $token0 = $this->normalizeToken($request->tokenA);
        $token1 = $this->normalizeToken($request->tokenB);
        $amount0 = $request->amountA;
        $amount1 = $request->amountB;
        $amount0Min = $request->amountAMin;
        $amount1Min = $request->amountBMin;

        // 确保 token0 < token1
        if (strtolower($token0) > strtolower($token1)) {
            [$token0, $token1] = [$token1, $token0];
            [$amount0, $amount1] = [$amount1, $amount0];
            [$amount0Min, $amount1Min] = [$amount1Min, $amount0Min];
        }

        // 授权代币
        if (!$this->isNativeToken($request->tokenA)) {
            $this->ensureApproval($request->privateKey, $request->tokenA, $this->positionManagerAddress, $request->amountA);
        }
        if (!$this->isNativeToken($request->tokenB)) {
            $this->ensureApproval($request->privateKey, $request->tokenB, $this->positionManagerAddress, $request->amountB);
        }

        // 获取费率和 tick 范围
        $feeTier = $request->options['feeTier'] ?? 3000;
        $tickLower = $request->options['tickLower'] ?? -887220; // 全范围
        $tickUpper = $request->options['tickUpper'] ?? 887220;

        $positionManager = new EvmContract($this->adapter, $this->positionManagerAddress, self::POSITION_MANAGER_ABI);

        $params = [
            'token0' => $token0,
            'token1' => $token1,
            'fee' => $feeTier,
            'tickLower' => $tickLower,
            'tickUpper' => $tickUpper,
            'amount0Desired' => $amount0,
            'amount1Desired' => $amount1,
            'amount0Min' => $amount0Min,
            'amount1Min' => $amount1Min,
            'recipient' => $recipient,
            'deadline' => $deadline,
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
        $signer = new \Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer($request->privateKey);
        $recipient = $request->recipient ?? $signer->getAddress();
        $deadline = $this->getDeadline($request->deadline);

        // V3 中 liquidity 字段存储的是 tokenId
        $tokenId = $request->liquidity;

        $positionManager = new EvmContract($this->adapter, $this->positionManagerAddress, self::POSITION_MANAGER_ABI);

        // 获取仓位信息
        $position = $positionManager->call('positions', [$tokenId]);
        $liquidity = (string) $position[7]; // liquidity 字段

        // 减少流动性
        $decreaseParams = [
            'tokenId' => $tokenId,
            'liquidity' => $liquidity,
            'amount0Min' => $request->amountAMin,
            'amount1Min' => $request->amountBMin,
            'deadline' => $deadline,
        ];

        return $positionManager->execute($request->privateKey, 'decreaseLiquidity', [$decreaseParams], $request->options);
    }

    public function getPositions(string $owner): array
    {
        $positionManager = new EvmContract($this->adapter, $this->positionManagerAddress, self::POSITION_MANAGER_ABI);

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
    }

    public function getPosition(string $positionId): ?PositionData
    {
        try {
            $positionManager = new EvmContract($this->adapter, $this->positionManagerAddress, self::POSITION_MANAGER_ABI);
            $position = $positionManager->call('positions', [$positionId]);

            $liquidity = (string) $position[7];
            if ($liquidity === '0') {
                return null;
            }

            return new PositionData(
                id: $positionId,
                tokenA: $position[2], // token0
                tokenB: $position[3], // token1
                liquidity: $liquidity,
                amountA: (string) $position[10], // tokensOwed0
                amountB: (string) $position[11], // tokensOwed1
                tickLower: (int) $position[5],
                tickUpper: (int) $position[6],
                fee: bcdiv((string) $position[4], '10000', 4),
                extra: [
                    'version' => 'V3',
                    'tokenId' => $positionId,
                    'feeTier' => (int) $position[4],
                ],
            );
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * 获取池地址
     */
    public function getPoolAddress(string $tokenA, string $tokenB, int $fee): string
    {
        $factory = new EvmContract($this->adapter, $this->factoryAddress, self::FACTORY_ABI);
        return $factory->call('getPool', [$tokenA, $tokenB, $fee]);
    }

    /**
     * 获取池信息
     */
    public function getPoolInfo(string $tokenA, string $tokenB, int $fee): ?array
    {
        $poolAddress = $this->getPoolAddress(
            $this->normalizeToken($tokenA),
            $this->normalizeToken($tokenB),
            $fee
        );

        if ($poolAddress === '0x0000000000000000000000000000000000000000') {
            return null;
        }

        $pool = new EvmContract($this->adapter, $poolAddress, self::POOL_ABI);
        $slot0 = $pool->call('slot0');

        return [
            'address' => $poolAddress,
            'token0' => $pool->call('token0'),
            'token1' => $pool->call('token1'),
            'fee' => $pool->call('fee'),
            'liquidity' => (string) $pool->call('liquidity'),
            'sqrtPriceX96' => (string) $slot0[0],
            'tick' => (int) $slot0[1],
        ];
    }

    /**
     * 估算价格影响
     */
    protected function estimatePriceImpact(string $tokenIn, string $tokenOut, int $fee, string $amountIn, string $amountOut): string
    {
        try {
            $poolInfo = $this->getPoolInfo($tokenIn, $tokenOut, $fee);
            if ($poolInfo === null) {
                return '0';
            }

            // 简化计算：基于流动性估算
            $liquidity = $poolInfo['liquidity'];
            if ($liquidity === '0') {
                return '0';
            }

            // 价格影响 ≈ amountIn / liquidity * 100
            $impact = gmp_div(
                gmp_mul(gmp_init($amountIn), gmp_init('10000')),
                gmp_init($liquidity)
            );

            return bcdiv(gmp_strval($impact), '100', 4);
        } catch (\Exception $e) {
            return '0';
        }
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
