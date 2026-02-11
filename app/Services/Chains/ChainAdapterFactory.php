<?php

namespace Modules\Web3Wallet\Services\Chains;

use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Enums\ChainType;
use Modules\Web3Wallet\Services\Chains\Contracts\ChainAdapterInterface;
use Modules\Web3Wallet\Services\Chains\Evm\EvmAdapter;
use Modules\Web3Wallet\Services\Chains\Tron\TronAdapter;
use Modules\Web3Wallet\Services\Chains\Solana\SolanaAdapter;

class ChainAdapterFactory
{
    protected static array $adapters = [];

    /**
     * 获取链适配器
     */
    public static function make(Chain $chain): ChainAdapterInterface
    {
        $cacheKey = $chain->id . '_' . $chain->rpc_url;

        if (!isset(self::$adapters[$cacheKey])) {
            self::$adapters[$cacheKey] = self::createAdapter($chain);
        }

        return self::$adapters[$cacheKey];
    }

    /**
     * 创建适配器实例
     */
    protected static function createAdapter(Chain $chain): ChainAdapterInterface
    {
        return match ($chain->type) {
            ChainType::EVM => new EvmAdapter($chain),
            ChainType::TRON => new TronAdapter($chain),
            ChainType::SOLANA => new SolanaAdapter($chain),
            default => throw new \Exception("不支持的链类型: {$chain->type->value}"),
        };
    }

    /**
     * 清除缓存的适配器
     */
    public static function clearCache(?int $chainId = null): void
    {
        if ($chainId === null) {
            self::$adapters = [];
        } else {
            foreach (self::$adapters as $key => $adapter) {
                if (str_starts_with($key, $chainId . '_')) {
                    unset(self::$adapters[$key]);
                }
            }
        }
    }

    /**
     * 根据链类型获取支持的功能
     */
    public static function getSupportedFeatures(ChainType $type): array
    {
        $baseFeatures = [
            'generate_wallet' => true,
            'import_private_key' => true,
            'get_balance' => true,
            'get_token_balance' => true,
            'transfer' => true,
            'transfer_token' => true,
            'get_transaction' => true,
            'estimate_fee' => true,
        ];

        return match ($type) {
            ChainType::EVM => array_merge($baseFeatures, [
                'import_mnemonic' => true,
                'contract_call' => true,
                'contract_execute' => true,
                'eip1559' => true,
            ]),
            ChainType::TRON => array_merge($baseFeatures, [
                'import_mnemonic' => true,
                'contract_call' => true,
                'contract_execute' => true,
                'energy_bandwidth' => true,
            ]),
            ChainType::SOLANA => array_merge($baseFeatures, [
                'import_mnemonic' => true,
                'contract_call' => false,
                'contract_execute' => false,
                'spl_token' => true,
            ]),
            default => $baseFeatures,
        };
    }
}
