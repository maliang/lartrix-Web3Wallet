<?php

namespace Modules\Web3Wallet\Services;

use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Models\Token;
use Modules\Web3Wallet\Models\Wallet;
use Modules\Web3Wallet\Models\WalletBalance;
use Modules\Web3Wallet\Services\Chains\ChainAdapterFactory;

class BalanceService
{
    /**
     * 同步钱包在指定链上的原生币余额
     */
    public function syncNativeBalance(Wallet $wallet, Chain $chain): WalletBalance
    {
        $adapter = ChainAdapterFactory::make($chain);
        $balance = $adapter->getBalance($wallet->address);

        return WalletBalance::updateOrCreate(
            [
                'wallet_id' => $wallet->id,
                'chain_id' => $chain->id,
                'token_id' => null,
            ],
            [
                'balance' => $balance,
                'synced_at' => now(),
            ]
        );
    }

    /**
     * 同步钱包在指定链上的代币余额
     */
    public function syncTokenBalance(Wallet $wallet, Chain $chain, Token $token): WalletBalance
    {
        $adapter = ChainAdapterFactory::make($chain);
        $balance = $adapter->getTokenBalance(
            $wallet->address,
            $token->contract_address,
            $token->decimals
        );

        return WalletBalance::updateOrCreate(
            [
                'wallet_id' => $wallet->id,
                'chain_id' => $chain->id,
                'token_id' => $token->id,
            ],
            [
                'balance' => $balance,
                'synced_at' => now(),
            ]
        );
    }

    /**
     * 同步钱包在指定链上的所有余额
     */
    public function syncAllBalances(Wallet $wallet, Chain $chain): array
    {
        $balances = [];

        // 同步原生币余额
        try {
            $balances[] = $this->syncNativeBalance($wallet, $chain);
        } catch (\Exception $e) {
            \Log::warning('同步原生币余额失败', [
                'wallet_id' => $wallet->id,
                'chain_id' => $chain->id,
                'error' => $e->getMessage(),
            ]);
        }

        // 同步所有启用的代币余额
        $tokens = Token::onChain($chain->id)->active()->where('is_native', false)->get();
        foreach ($tokens as $token) {
            try {
                $balances[] = $this->syncTokenBalance($wallet, $chain, $token);
            } catch (\Exception $e) {
                \Log::warning('同步代币余额失败', [
                    'wallet_id' => $wallet->id,
                    'chain_id' => $chain->id,
                    'token_id' => $token->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $balances;
    }

    /**
     * 同步钱包在所有链上的余额
     */
    public function syncWalletAllChains(Wallet $wallet): array
    {
        $balances = [];
        $chains = Chain::active()->get();

        foreach ($chains as $chain) {
            try {
                $chainBalances = $this->syncAllBalances($wallet, $chain);
                $balances = array_merge($balances, $chainBalances);
            } catch (\Exception $e) {
                \Log::warning('同步链余额失败', [
                    'wallet_id' => $wallet->id,
                    'chain_id' => $chain->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $balances;
    }

    /**
     * 获取钱包余额汇总
     */
    public function getWalletBalanceSummary(Wallet $wallet): array
    {
        $balances = $wallet->balances()
            ->with(['chain', 'token'])
            ->get();

        $summary = [
            'total_usd' => '0',
            'chains' => [],
        ];

        foreach ($balances as $balance) {
            $chainSlug = $balance->chain->slug;

            if (!isset($summary['chains'][$chainSlug])) {
                $summary['chains'][$chainSlug] = [
                    'chain' => $balance->chain,
                    'native' => null,
                    'tokens' => [],
                    'total_usd' => '0',
                ];
            }

            if ($balance->token_id === null) {
                $summary['chains'][$chainSlug]['native'] = $balance;
            } else {
                $summary['chains'][$chainSlug]['tokens'][] = $balance;
            }

            $summary['chains'][$chainSlug]['total_usd'] = bcadd(
                $summary['chains'][$chainSlug]['total_usd'],
                $balance->balance_usd,
                10
            );

            $summary['total_usd'] = bcadd($summary['total_usd'], $balance->balance_usd, 10);
        }

        return $summary;
    }

    /**
     * 更新余额的 USD 价值
     */
    public function updateBalanceUsdValue(WalletBalance $balance): WalletBalance
    {
        $priceUsd = '0';

        if ($balance->token_id) {
            $priceUsd = $balance->token->price_usd ?? '0';
            $decimals = $balance->token->decimals;
        } else {
            $decimals = $balance->chain->decimals;
        }

        $formattedBalance = bcdiv($balance->balance, bcpow('10', (string)$decimals, 0), $decimals);
        $balanceUsd = bcmul($formattedBalance, $priceUsd, 10);

        $balance->update(['balance_usd' => $balanceUsd]);

        return $balance;
    }
}
