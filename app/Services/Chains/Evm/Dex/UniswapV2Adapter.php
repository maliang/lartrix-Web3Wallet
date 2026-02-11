<?php

namespace Modules\Web3Wallet\Services\Chains\Evm\Dex;

use function gmp_add;
use function gmp_cmp;
use function gmp_div;
use function gmp_init;
use function gmp_mul;
use function gmp_strval;
use function gmp_sub;

use Modules\Web3Wallet\Services\Chains\DataObjects\AddLiquidityRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\PositionData;
use Modules\Web3Wallet\Services\Chains\DataObjects\QuoteResult;
use Modules\Web3Wallet\Services\Chains\DataObjects\RemoveLiquidityRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\SwapRequest;
use Modules\Web3Wallet\Services\Chains\Evm\EvmContract;

/**
 * Uniswap V2 适配器
 *
 * 支持 Uniswap V2 及其分叉（SushiSwap 等）
 */
class UniswapV2Adapter extends AbstractDexAdapter
{
    // Uniswap V2 Router ABI
    protected const ROUTER_ABI = [
        // 查询
        ['type' => 'function', 'name' => 'factory', 'inputs' => [], 'outputs' => [['type' => 'address']]],
        ['type' => 'function', 'name' => 'WETH', 'inputs' => [], 'outputs' => [['type' => 'address']]],
        ['type' => 'function', 'name' => 'getAmountsOut', 'inputs' => [['type' => 'uint256', 'name' => 'amountIn'], ['type' => 'address[]', 'name' => 'path']], 'outputs' => [['type' => 'uint256[]']]],
        ['type' => 'function', 'name' => 'getAmountsIn', 'inputs' => [['type' => 'uint256', 'name' => 'amountOut'], ['type' => 'address[]', 'name' => 'path']], 'outputs' => [['type' => 'uint256[]']]],
        ['type' => 'function', 'name' => 'quote', 'inputs' => [['type' => 'uint256', 'name' => 'amountA'], ['type' => 'uint256', 'name' => 'reserveA'], ['type' => 'uint256', 'name' => 'reserveB']], 'outputs' => [['type' => 'uint256']]],

        // Swap
        ['type' => 'function', 'name' => 'swapExactTokensForTokens', 'inputs' => [['type' => 'uint256', 'name' => 'amountIn'], ['type' => 'uint256', 'name' => 'amountOutMin'], ['type' => 'address[]', 'name' => 'path'], ['type' => 'address', 'name' => 'to'], ['type' => 'uint256', 'name' => 'deadline']], 'outputs' => [['type' => 'uint256[]']]],
        ['type' => 'function', 'name' => 'swapTokensForExactTokens', 'inputs' => [['type' => 'uint256', 'name' => 'amountOut'], ['type' => 'uint256', 'name' => 'amountInMax'], ['type' => 'address[]', 'name' => 'path'], ['type' => 'address', 'name' => 'to'], ['type' => 'uint256', 'name' => 'deadline']], 'outputs' => [['type' => 'uint256[]']]],
        ['type' => 'function', 'name' => 'swapExactETHForTokens', 'inputs' => [['type' => 'uint256', 'name' => 'amountOutMin'], ['type' => 'address[]', 'name' => 'path'], ['type' => 'address', 'name' => 'to'], ['type' => 'uint256', 'name' => 'deadline']], 'outputs' => [['type' => 'uint256[]']]],
        ['type' => 'function', 'name' => 'swapTokensForExactETH', 'inputs' => [['type' => 'uint256', 'name' => 'amountOut'], ['type' => 'uint256', 'name' => 'amountInMax'], ['type' => 'address[]', 'name' => 'path'], ['type' => 'address', 'name' => 'to'], ['type' => 'uint256', 'name' => 'deadline']], 'outputs' => [['type' => 'uint256[]']]],
        ['type' => 'function', 'name' => 'swapExactTokensForETH', 'inputs' => [['type' => 'uint256', 'name' => 'amountIn'], ['type' => 'uint256', 'name' => 'amountOutMin'], ['type' => 'address[]', 'name' => 'path'], ['type' => 'address', 'name' => 'to'], ['type' => 'uint256', 'name' => 'deadline']], 'outputs' => [['type' => 'uint256[]']]],
        ['type' => 'function', 'name' => 'swapETHForExactTokens', 'inputs' => [['type' => 'uint256', 'name' => 'amountOut'], ['type' => 'address[]', 'name' => 'path'], ['type' => 'address', 'name' => 'to'], ['type' => 'uint256', 'name' => 'deadline']], 'outputs' => [['type' => 'uint256[]']]],

        // 流动性
        ['type' => 'function', 'name' => 'addLiquidity', 'inputs' => [['type' => 'address', 'name' => 'tokenA'], ['type' => 'address', 'name' => 'tokenB'], ['type' => 'uint256', 'name' => 'amountADesired'], ['type' => 'uint256', 'name' => 'amountBDesired'], ['type' => 'uint256', 'name' => 'amountAMin'], ['type' => 'uint256', 'name' => 'amountBMin'], ['type' => 'address', 'name' => 'to'], ['type' => 'uint256', 'name' => 'deadline']], 'outputs' => [['type' => 'uint256'], ['type' => 'uint256'], ['type' => 'uint256']]],
        ['type' => 'function', 'name' => 'addLiquidityETH', 'inputs' => [['type' => 'address', 'name' => 'token'], ['type' => 'uint256', 'name' => 'amountTokenDesired'], ['type' => 'uint256', 'name' => 'amountTokenMin'], ['type' => 'uint256', 'name' => 'amountETHMin'], ['type' => 'address', 'name' => 'to'], ['type' => 'uint256', 'name' => 'deadline']], 'outputs' => [['type' => 'uint256'], ['type' => 'uint256'], ['type' => 'uint256']]],
        ['type' => 'function', 'name' => 'removeLiquidity', 'inputs' => [['type' => 'address', 'name' => 'tokenA'], ['type' => 'address', 'name' => 'tokenB'], ['type' => 'uint256', 'name' => 'liquidity'], ['type' => 'uint256', 'name' => 'amountAMin'], ['type' => 'uint256', 'name' => 'amountBMin'], ['type' => 'address', 'name' => 'to'], ['type' => 'uint256', 'name' => 'deadline']], 'outputs' => [['type' => 'uint256'], ['type' => 'uint256']]],
        ['type' => 'function', 'name' => 'removeLiquidityETH', 'inputs' => [['type' => 'address', 'name' => 'token'], ['type' => 'uint256', 'name' => 'liquidity'], ['type' => 'uint256', 'name' => 'amountTokenMin'], ['type' => 'uint256', 'name' => 'amountETHMin'], ['type' => 'address', 'name' => 'to'], ['type' => 'uint256', 'name' => 'deadline']], 'outputs' => [['type' => 'uint256'], ['type' => 'uint256']]],
    ];

    // Uniswap V2 Factory ABI
    protected const FACTORY_ABI = [
        ['type' => 'function', 'name' => 'getPair', 'inputs' => [['type' => 'address', 'name' => 'tokenA'], ['type' => 'address', 'name' => 'tokenB']], 'outputs' => [['type' => 'address']]],
        ['type' => 'function', 'name' => 'allPairs', 'inputs' => [['type' => 'uint256']], 'outputs' => [['type' => 'address']]],
        ['type' => 'function', 'name' => 'allPairsLength', 'inputs' => [], 'outputs' => [['type' => 'uint256']]],
    ];

    // Uniswap V2 Pair ABI
    protected const PAIR_ABI = [
        ['type' => 'function', 'name' => 'token0', 'inputs' => [], 'outputs' => [['type' => 'address']]],
        ['type' => 'function', 'name' => 'token1', 'inputs' => [], 'outputs' => [['type' => 'address']]],
        ['type' => 'function', 'name' => 'getReserves', 'inputs' => [], 'outputs' => [['type' => 'uint112', 'name' => 'reserve0'], ['type' => 'uint112', 'name' => 'reserve1'], ['type' => 'uint32', 'name' => 'blockTimestampLast']]],
        ['type' => 'function', 'name' => 'totalSupply', 'inputs' => [], 'outputs' => [['type' => 'uint256']]],
        ['type' => 'function', 'name' => 'balanceOf', 'inputs' => [['type' => 'address']], 'outputs' => [['type' => 'uint256']]],
        ['type' => 'function', 'name' => 'approve', 'inputs' => [['type' => 'address', 'name' => 'spender'], ['type' => 'uint256', 'name' => 'value']], 'outputs' => [['type' => 'bool']]],
    ];

    // 默认合约地址（以太坊主网）
    protected const DEFAULT_ADDRESSES = [
        1 => [ // Ethereum Mainnet
            'router' => '0x7a250d5630B4cF539739dF2C5dAcb4c659F2488D',
            'factory' => '0x5C69bEe701ef814a2B6a3EDD4B1652CB9cc5aA6f',
            'weth' => '0xC02aaA39b223FE8D0A0e5C4F27eAD9083C756Cc2',
        ],
        5 => [ // Goerli Testnet
            'router' => '0x7a250d5630B4cF539739dF2C5dAcb4c659F2488D',
            'factory' => '0x5C69bEe701ef814a2B6a3EDD4B1652CB9cc5aA6f',
            'weth' => '0xB4FBF271143F4FBf7B91A5ded31805e42b2208d6',
        ],
        11155111 => [ // Sepolia Testnet
            'router' => '0xC532a74256D3Db42D0Bf7a0400fEFDbad7694008',
            'factory' => '0x7E0987E5b3a30e3f2828572Bb659A548460a3003',
            'weth' => '0x7b79995e5f793A07Bc00c21412e50Ecae098E7f9',
        ],
    ];

    protected function initializeAddresses(): void
    {
        $chainId = $this->adapter->getChainId();
        $defaults = static::DEFAULT_ADDRESSES[$chainId] ?? static::DEFAULT_ADDRESSES[1];

        $this->routerAddress = $this->config['router'] ?? $defaults['router'];
        $this->factoryAddress = $this->config['factory'] ?? $defaults['factory'];
        $this->wethAddress = $this->config['weth'] ?? $defaults['weth'];
    }

    public function getName(): string
    {
        return 'Uniswap';
    }

    public function getVersion(): string
    {
        return 'V2';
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
        $path = $this->buildPath($tokenIn, $tokenOut);
        $router = new EvmContract($this->adapter, $this->routerAddress, self::ROUTER_ABI);

        $amounts = $router->call('getAmountsOut', [$amountIn, $path]);
        $amountOut = (string) $amounts[count($amounts) - 1];

        // 获取储备量计算价格影响
        $pairAddress = $this->getPairAddress($this->normalizeToken($tokenIn), $this->normalizeToken($tokenOut));
        $priceImpact = '0';

        if ($pairAddress !== '0x0000000000000000000000000000000000000000') {
            $pair = new EvmContract($this->adapter, $pairAddress, self::PAIR_ABI);
            $reserves = $pair->call('getReserves');
            $token0 = strtolower($pair->call('token0'));

            $normalizedIn = strtolower($this->normalizeToken($tokenIn));
            $reserveIn = $token0 === $normalizedIn ? (string) $reserves[0] : (string) $reserves[1];
            $reserveOut = $token0 === $normalizedIn ? (string) $reserves[1] : (string) $reserves[0];

            $priceImpact = $this->calculatePriceImpact($amountIn, $amountOut, $reserveIn, $reserveOut);
        }

        // 计算价格
        $price = gmp_cmp(gmp_init($amountIn), 0) > 0
            ? bcdiv($amountOut, $amountIn, 18)
            : '0';

        return new QuoteResult(
            amountIn: $amountIn,
            amountOut: $amountOut,
            price: $price,
            priceImpact: $priceImpact,
            route: $path,
            fee: '0.3', // V2 固定 0.3% 手续费
            extra: [
                'dex' => $this->getName(),
                'version' => $this->getVersion(),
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
        $tokenOutIsNative = $this->isNativeToken($request->tokenOut);

        $path = $this->buildPath($request->tokenIn, $request->tokenOut);

        // 计算最小输出
        $amountOutMin = $request->amountOutMin;
        if ($request->slippageBps !== null && $amountOutMin === '0') {
            $quote = $this->getQuote($request->tokenIn, $request->tokenOut, $request->amountIn);
            $amountOutMin = $this->applySlippage($quote->amountOut, $request->slippageBps);
        }

        $router = new EvmContract($this->adapter, $this->routerAddress, self::ROUTER_ABI);

        // 授权代币
        if (!$tokenInIsNative) {
            $this->ensureApproval($request->privateKey, $request->tokenIn, $this->routerAddress, $request->amountIn);
        }

        // 选择合适的 swap 方法
        if ($tokenInIsNative) {
            // ETH -> Token
            return $router->execute(
                $request->privateKey,
                'swapExactETHForTokens',
                [$amountOutMin, $path, $recipient, $deadline],
                array_merge($request->options, ['value' => $request->amountIn])
            );
        } elseif ($tokenOutIsNative) {
            // Token -> ETH
            return $router->execute(
                $request->privateKey,
                'swapExactTokensForETH',
                [$request->amountIn, $amountOutMin, $path, $recipient, $deadline],
                $request->options
            );
        } else {
            // Token -> Token
            return $router->execute(
                $request->privateKey,
                'swapExactTokensForTokens',
                [$request->amountIn, $amountOutMin, $path, $recipient, $deadline],
                $request->options
            );
        }
    }

    public function addLiquidity(AddLiquidityRequest $request): string
    {
        $signer = new \Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer($request->privateKey);
        $from = $signer->getAddress();
        $recipient = $request->recipient ?? $from;
        $deadline = $this->getDeadline($request->deadline);

        $tokenAIsNative = $this->isNativeToken($request->tokenA);
        $tokenBIsNative = $this->isNativeToken($request->tokenB);

        $router = new EvmContract($this->adapter, $this->routerAddress, self::ROUTER_ABI);

        if ($tokenAIsNative || $tokenBIsNative) {
            // 一个是原生代币
            $token = $tokenAIsNative ? $request->tokenB : $request->tokenA;
            $amountToken = $tokenAIsNative ? $request->amountB : $request->amountA;
            $amountTokenMin = $tokenAIsNative ? $request->amountBMin : $request->amountAMin;
            $amountETH = $tokenAIsNative ? $request->amountA : $request->amountB;
            $amountETHMin = $tokenAIsNative ? $request->amountAMin : $request->amountBMin;

            // 授权代币
            $this->ensureApproval($request->privateKey, $token, $this->routerAddress, $amountToken);

            return $router->execute(
                $request->privateKey,
                'addLiquidityETH',
                [$token, $amountToken, $amountTokenMin, $amountETHMin, $recipient, $deadline],
                array_merge($request->options, ['value' => $amountETH])
            );
        } else {
            // 两个都是 ERC20
            $this->ensureApproval($request->privateKey, $request->tokenA, $this->routerAddress, $request->amountA);
            $this->ensureApproval($request->privateKey, $request->tokenB, $this->routerAddress, $request->amountB);

            return $router->execute(
                $request->privateKey,
                'addLiquidity',
                [
                    $request->tokenA,
                    $request->tokenB,
                    $request->amountA,
                    $request->amountB,
                    $request->amountAMin,
                    $request->amountBMin,
                    $recipient,
                    $deadline,
                ],
                $request->options
            );
        }
    }

    public function removeLiquidity(RemoveLiquidityRequest $request): string
    {
        $signer = new \Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer($request->privateKey);
        $from = $signer->getAddress();
        $recipient = $request->recipient ?? $from;
        $deadline = $this->getDeadline($request->deadline);

        $tokenAIsNative = $this->isNativeToken($request->tokenA);
        $tokenBIsNative = $this->isNativeToken($request->tokenB);

        // 获取 LP 代币地址并授权
        $pairAddress = $this->getPairAddress(
            $this->normalizeToken($request->tokenA),
            $this->normalizeToken($request->tokenB)
        );
        $this->ensureApproval($request->privateKey, $pairAddress, $this->routerAddress, $request->liquidity);

        $router = new EvmContract($this->adapter, $this->routerAddress, self::ROUTER_ABI);

        if ($tokenAIsNative || $tokenBIsNative) {
            $token = $tokenAIsNative ? $request->tokenB : $request->tokenA;
            $amountTokenMin = $tokenAIsNative ? $request->amountBMin : $request->amountAMin;
            $amountETHMin = $tokenAIsNative ? $request->amountAMin : $request->amountBMin;

            return $router->execute(
                $request->privateKey,
                'removeLiquidityETH',
                [$token, $request->liquidity, $amountTokenMin, $amountETHMin, $recipient, $deadline],
                $request->options
            );
        } else {
            return $router->execute(
                $request->privateKey,
                'removeLiquidity',
                [
                    $request->tokenA,
                    $request->tokenB,
                    $request->liquidity,
                    $request->amountAMin,
                    $request->amountBMin,
                    $recipient,
                    $deadline,
                ],
                $request->options
            );
        }
    }

    public function getPositions(string $owner): array
    {
        // V2 没有 NFT 仓位，需要遍历已知的交易对
        // 这里返回空数组，实际使用时需要传入已知的交易对列表
        return [];
    }

    public function getPosition(string $positionId): ?PositionData
    {
        // positionId 格式: pairAddress
        $pairAddress = $positionId;

        // 验证地址有效性
        if ($pairAddress === '0x0000000000000000000000000000000000000000') {
            return null;
        }

        try {
            $pair = new EvmContract($this->adapter, $pairAddress, self::PAIR_ABI);

            $token0 = $pair->call('token0');
            $token1 = $pair->call('token1');
            $reserves = $pair->call('getReserves');
            $totalSupply = $pair->call('totalSupply');

            return new PositionData(
                id: $pairAddress,
                tokenA: $token0,
                tokenB: $token1,
                liquidity: (string) $totalSupply,
                amountA: (string) $reserves[0],
                amountB: (string) $reserves[1],
                extra: [
                    'version' => 'V2',
                    'pairAddress' => $pairAddress,
                ],
            );
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * 获取用户在指定交易对的 LP 余额
     */
    public function getLpBalance(string $owner, string $tokenA, string $tokenB): string
    {
        $pairAddress = $this->getPairAddress(
            $this->normalizeToken($tokenA),
            $this->normalizeToken($tokenB)
        );

        if ($pairAddress === '0x0000000000000000000000000000000000000000') {
            return '0';
        }

        $pair = new EvmContract($this->adapter, $pairAddress, self::PAIR_ABI);
        return (string) $pair->call('balanceOf', [$owner]);
    }

    /**
     * 获取交易对地址
     */
    public function getPairAddress(string $tokenA, string $tokenB): string
    {
        $factory = new EvmContract($this->adapter, $this->factoryAddress, self::FACTORY_ABI);
        return $factory->call('getPair', [$tokenA, $tokenB]);
    }

    /**
     * 获取交易对储备量
     */
    public function getReserves(string $tokenA, string $tokenB): array
    {
        $pairAddress = $this->getPairAddress(
            $this->normalizeToken($tokenA),
            $this->normalizeToken($tokenB)
        );

        if ($pairAddress === '0x0000000000000000000000000000000000000000') {
            return ['reserveA' => '0', 'reserveB' => '0'];
        }

        $pair = new EvmContract($this->adapter, $pairAddress, self::PAIR_ABI);
        $token0 = strtolower($pair->call('token0'));
        $reserves = $pair->call('getReserves');

        $normalizedA = strtolower($this->normalizeToken($tokenA));

        return [
            'reserveA' => $token0 === $normalizedA ? (string) $reserves[0] : (string) $reserves[1],
            'reserveB' => $token0 === $normalizedA ? (string) $reserves[1] : (string) $reserves[0],
        ];
    }

    /**
     * 构建交易路径
     */
    protected function buildPath(string $tokenIn, string $tokenOut): array
    {
        $normalizedIn = $this->normalizeToken($tokenIn);
        $normalizedOut = $this->normalizeToken($tokenOut);

        // 检查是否有直接交易对
        $directPair = $this->getPairAddress($normalizedIn, $normalizedOut);
        if ($directPair !== '0x0000000000000000000000000000000000000000') {
            return [$normalizedIn, $normalizedOut];
        }

        // 尝试通过 WETH 路由
        $pairInWeth = $this->getPairAddress($normalizedIn, $this->wethAddress);
        $pairWethOut = $this->getPairAddress($this->wethAddress, $normalizedOut);

        if (
            $pairInWeth !== '0x0000000000000000000000000000000000000000' &&
            $pairWethOut !== '0x0000000000000000000000000000000000000000'
        ) {
            return [$normalizedIn, $this->wethAddress, $normalizedOut];
        }

        // 默认直接路径（可能会失败）
        return [$normalizedIn, $normalizedOut];
    }
}
