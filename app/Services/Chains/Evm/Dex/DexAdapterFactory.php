<?php

namespace Modules\Web3Wallet\Services\Chains\Evm\Dex;

use Modules\Web3Wallet\Services\Chains\Contracts\DexAdapterInterface;
use Modules\Web3Wallet\Services\Chains\Evm\EvmAdapter;

/**
 * DEX 适配器工厂
 *
 * 根据 DEX 名称和版本创建对应的适配器实例
 */
class DexAdapterFactory
{
    // 支持的 DEX 列表
    public const SUPPORTED_DEX = [
        'uniswap' => [
            'v2' => UniswapV2Adapter::class,
            'v3' => UniswapV3Adapter::class,
            'v4' => UniswapV4Adapter::class,
        ],
        'pancakeswap' => [
            'v2' => PancakeSwapV2Adapter::class,
            'v3' => PancakeSwapV3Adapter::class,
        ],
        'sushiswap' => [
            'v2' => UniswapV2Adapter::class, // SushiSwap 使用 Uniswap V2 接口
        ],
    ];

    // 链默认 DEX 配置
    protected const CHAIN_DEFAULTS = [
        1 => ['dex' => 'uniswap', 'version' => 'v3'],      // Ethereum
        56 => ['dex' => 'pancakeswap', 'version' => 'v3'], // BSC
        97 => ['dex' => 'pancakeswap', 'version' => 'v3'], // BSC Testnet
        42161 => ['dex' => 'uniswap', 'version' => 'v3'],  // Arbitrum
        10 => ['dex' => 'uniswap', 'version' => 'v3'],     // Optimism
        137 => ['dex' => 'uniswap', 'version' => 'v3'],    // Polygon
        8453 => ['dex' => 'uniswap', 'version' => 'v3'],   // Base
        324 => ['dex' => 'pancakeswap', 'version' => 'v3'], // zkSync Era
        43114 => ['dex' => 'uniswap', 'version' => 'v3'],  // Avalanche
    ];

    /**
     * 创建 DEX 适配器
     *
     * @param EvmAdapter $evmAdapter EVM 适配器
     * @param string $dex DEX 名称 (uniswap, pancakeswap, sushiswap)
     * @param string $version 版本 (v2, v3, v4)
     * @param array $config 自定义配置（合约地址等）
     */
    public static function create(
        EvmAdapter $evmAdapter,
        string $dex,
        string $version = 'v3',
        array $config = []
    ): DexAdapterInterface {
        $dex = strtolower($dex);
        $version = strtolower($version);

        if (!isset(self::SUPPORTED_DEX[$dex])) {
            throw new \InvalidArgumentException("Unsupported DEX: {$dex}. Supported: " . implode(', ', array_keys(self::SUPPORTED_DEX)));
        }

        if (!isset(self::SUPPORTED_DEX[$dex][$version])) {
            throw new \InvalidArgumentException("Unsupported version {$version} for {$dex}. Supported: " . implode(', ', array_keys(self::SUPPORTED_DEX[$dex])));
        }

        $adapterClass = self::SUPPORTED_DEX[$dex][$version];

        return new $adapterClass($evmAdapter, $config);
    }

    /**
     * 根据链 ID 创建默认 DEX 适配器
     *
     * @param EvmAdapter $evmAdapter EVM 适配器
     * @param array $config 自定义配置
     */
    public static function createDefault(EvmAdapter $evmAdapter, array $config = []): DexAdapterInterface
    {
        $chainId = $evmAdapter->getChainId();
        $defaults = self::CHAIN_DEFAULTS[$chainId] ?? ['dex' => 'uniswap', 'version' => 'v3'];

        return self::create($evmAdapter, $defaults['dex'], $defaults['version'], $config);
    }

    /**
     * 创建 Uniswap V2 适配器
     */
    public static function uniswapV2(EvmAdapter $evmAdapter, array $config = []): UniswapV2Adapter
    {
        return new UniswapV2Adapter($evmAdapter, $config);
    }

    /**
     * 创建 Uniswap V3 适配器
     */
    public static function uniswapV3(EvmAdapter $evmAdapter, array $config = []): UniswapV3Adapter
    {
        return new UniswapV3Adapter($evmAdapter, $config);
    }

    /**
     * 创建 Uniswap V4 适配器
     */
    public static function uniswapV4(EvmAdapter $evmAdapter, array $config = []): UniswapV4Adapter
    {
        return new UniswapV4Adapter($evmAdapter, $config);
    }

    /**
     * 创建 PancakeSwap V2 适配器
     */
    public static function pancakeSwapV2(EvmAdapter $evmAdapter, array $config = []): PancakeSwapV2Adapter
    {
        return new PancakeSwapV2Adapter($evmAdapter, $config);
    }

    /**
     * 创建 PancakeSwap V3 适配器
     */
    public static function pancakeSwapV3(EvmAdapter $evmAdapter, array $config = []): PancakeSwapV3Adapter
    {
        return new PancakeSwapV3Adapter($evmAdapter, $config);
    }

    /**
     * 获取支持的 DEX 列表
     */
    public static function getSupportedDex(): array
    {
        return array_keys(self::SUPPORTED_DEX);
    }

    /**
     * 获取 DEX 支持的版本
     */
    public static function getSupportedVersions(string $dex): array
    {
        $dex = strtolower($dex);
        return array_keys(self::SUPPORTED_DEX[$dex] ?? []);
    }

    /**
     * 获取链的默认 DEX 配置
     */
    public static function getChainDefault(int $chainId): ?array
    {
        return self::CHAIN_DEFAULTS[$chainId] ?? null;
    }

    /**
     * 检查 DEX 是否支持
     */
    public static function isSupported(string $dex, ?string $version = null): bool
    {
        $dex = strtolower($dex);

        if (!isset(self::SUPPORTED_DEX[$dex])) {
            return false;
        }

        if ($version !== null) {
            $version = strtolower($version);
            return isset(self::SUPPORTED_DEX[$dex][$version]);
        }

        return true;
    }
}
