<?php

namespace Modules\Web3Wallet\Services\Chains\Evm\Dex;

use function gmp_cmp;
use function gmp_div;
use function gmp_init;
use function gmp_mul;
use function gmp_strval;
use function gmp_sub;

use Modules\Web3Wallet\Services\Chains\Contracts\DexAdapterInterface;
use Modules\Web3Wallet\Services\Chains\DataObjects\AddLiquidityRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\PositionData;
use Modules\Web3Wallet\Services\Chains\DataObjects\QuoteResult;
use Modules\Web3Wallet\Services\Chains\DataObjects\RemoveLiquidityRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\SwapRequest;
use Modules\Web3Wallet\Services\Chains\Evm\EvmAdapter;
use Modules\Web3Wallet\Services\Chains\Evm\EvmContract;

/**
 * DEX 适配器抽象基类
 */
abstract class AbstractDexAdapter implements DexAdapterInterface
{
    protected EvmAdapter $adapter;
    protected array $config;

    // 常用代币地址（需要根据链配置）
    protected string $wethAddress;
    protected string $routerAddress;
    protected string $factoryAddress;

    // 常用 ABI
    protected const ERC20_ABI = [
        ['type' => 'function', 'name' => 'approve', 'inputs' => [['type' => 'address', 'name' => 'spender'], ['type' => 'uint256', 'name' => 'amount']], 'outputs' => [['type' => 'bool']]],
        ['type' => 'function', 'name' => 'allowance', 'inputs' => [['type' => 'address', 'name' => 'owner'], ['type' => 'address', 'name' => 'spender']], 'outputs' => [['type' => 'uint256']]],
        ['type' => 'function', 'name' => 'balanceOf', 'inputs' => [['type' => 'address', 'name' => 'account']], 'outputs' => [['type' => 'uint256']]],
        ['type' => 'function', 'name' => 'decimals', 'inputs' => [], 'outputs' => [['type' => 'uint8']]],
        ['type' => 'function', 'name' => 'symbol', 'inputs' => [], 'outputs' => [['type' => 'string']]],
        ['type' => 'function', 'name' => 'totalSupply', 'inputs' => [], 'outputs' => [['type' => 'uint256']]],
    ];

    public function __construct(EvmAdapter $adapter, array $config = [])
    {
        $this->adapter = $adapter;
        $this->config = $config;
        $this->initializeAddresses();
    }

    /**
     * 初始化合约地址（子类实现）
     */
    abstract protected function initializeAddresses(): void;

    /**
     * 获取 DEX 名称
     */
    abstract public function getName(): string;

    /**
     * 获取支持的版本
     */
    abstract public function getVersion(): string;

    /**
     * 检查是否为原生代币（ETH/BNB 等）
     */
    protected function isNativeToken(string $token): bool
    {
        $nativeAddresses = [
            '0x0000000000000000000000000000000000000000',
            '0xeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee',
            'native',
            'eth',
            'bnb',
        ];

        return in_array(strtolower($token), $nativeAddresses, true);
    }

    /**
     * 将原生代币转换为 WETH 地址
     */
    protected function normalizeToken(string $token): string
    {
        return $this->isNativeToken($token) ? $this->wethAddress : $token;
    }

    /**
     * 获取代币精度
     */
    protected function getTokenDecimals(string $token): int
    {
        if ($this->isNativeToken($token)) {
            return 18;
        }

        $contract = new EvmContract($this->adapter, $token, self::ERC20_ABI);
        return (int) $contract->call('decimals');
    }

    /**
     * 获取代币余额
     */
    protected function getTokenBalance(string $token, string $owner): string
    {
        if ($this->isNativeToken($token)) {
            return $this->adapter->getBalance($owner);
        }

        $contract = new EvmContract($this->adapter, $token, self::ERC20_ABI);
        return (string) $contract->call('balanceOf', [$owner]);
    }

    /**
     * 检查并授权代币
     */
    protected function ensureApproval(string $privateKey, string $token, string $spender, string $amount): ?string
    {
        if ($this->isNativeToken($token)) {
            return null;
        }

        $signer = new \Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer($privateKey);
        $owner = $signer->getAddress();

        $contract = new EvmContract($this->adapter, $token, self::ERC20_ABI);
        $allowance = $contract->call('allowance', [$owner, $spender]);

        if (gmp_cmp(gmp_init($allowance), gmp_init($amount)) < 0) {
            // 授权最大值
            $maxUint256 = '115792089237316195423570985008687907853269984665640564039457584007913129639935';
            return $contract->execute($privateKey, 'approve', [$spender, $maxUint256]);
        }

        return null;
    }

    /**
     * 获取默认截止时间
     */
    protected function getDeadline(?int $deadline = null): int
    {
        return $deadline ?? (time() + 1200); // 默认 20 分钟
    }

    /**
     * 计算滑点后的最小输出
     */
    protected function applySlippage(string $amount, int $slippageBps): string
    {
        $slippageMultiplier = 10000 - $slippageBps;
        $result = gmp_div(gmp_mul(gmp_init($amount), $slippageMultiplier), 10000);
        return gmp_strval($result);
    }

    /**
     * 计算价格影响
     */
    protected function calculatePriceImpact(string $amountIn, string $amountOut, string $reserveIn, string $reserveOut): string
    {
        if ($reserveIn === '0' || $reserveOut === '0') {
            return '0';
        }

        // 理想输出 = amountIn * reserveOut / reserveIn
        $idealOutput = gmp_div(gmp_mul(gmp_init($amountIn), gmp_init($reserveOut)), gmp_init($reserveIn));

        if (gmp_cmp($idealOutput, 0) === 0) {
            return '0';
        }

        // 价格影响 = (idealOutput - amountOut) / idealOutput * 100
        $impact = gmp_div(
            gmp_mul(gmp_sub($idealOutput, gmp_init($amountOut)), gmp_init('10000')),
            $idealOutput
        );

        return bcdiv(gmp_strval($impact), '100', 4);
    }

    /**
     * 格式化金额为可读字符串
     */
    protected function formatAmount(string $amount, int $decimals): string
    {
        $divisor = bcpow('10', (string) $decimals);
        return bcdiv($amount, $divisor, $decimals);
    }

    /**
     * 解析金额为最小单位
     */
    protected function parseAmount(string $amount, int $decimals): string
    {
        $multiplier = bcpow('10', (string) $decimals);
        return bcmul($amount, $multiplier, 0);
    }

    /**
     * 获取 EVM 适配器
     */
    public function getEvmAdapter(): EvmAdapter
    {
        return $this->adapter;
    }

    /**
     * 获取路由合约地址
     */
    public function getRouterAddress(): string
    {
        return $this->routerAddress;
    }

    /**
     * 获取工厂合约地址
     */
    public function getFactoryAddress(): string
    {
        return $this->factoryAddress;
    }

    /**
     * 获取 WETH 地址
     */
    public function getWethAddress(): string
    {
        return $this->wethAddress;
    }
}
