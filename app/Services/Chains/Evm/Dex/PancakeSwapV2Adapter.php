<?php

namespace Modules\Web3Wallet\Services\Chains\Evm\Dex;

/**
 * PancakeSwap V2 适配器
 *
 * 继承 Uniswap V2，仅覆盖合约地址
 */
class PancakeSwapV2Adapter extends UniswapV2Adapter
{
    // PancakeSwap V2 合约地址
    protected const DEFAULT_ADDRESSES = [
        56 => [ // BSC Mainnet
            'router' => '0x10ED43C718714eb63d5aA57B78B54704E256024E',
            'factory' => '0xcA143Ce32Fe78f1f7019d7d551a6402fC5350c73',
            'weth' => '0xbb4CdB9CBd36B01bD1cBaEBF2De08d9173bc095c', // WBNB
        ],
        97 => [ // BSC Testnet
            'router' => '0xD99D1c33F9fC3444f8101754aBC46c52416550D1',
            'factory' => '0x6725F303b657a9451d8BA641348b6761A6CC7a17',
            'weth' => '0xae13d989daC2f0dEbFf460aC112a837C89BAa7cd', // WBNB
        ],
        1 => [ // Ethereum Mainnet
            'router' => '0xEfF92A263d31888d860bD50809A8D171709b7b1c',
            'factory' => '0x1097053Fd2ea711dad45caCcc45EfF7548fCB362',
            'weth' => '0xC02aaA39b223FE8D0A0e5C4F27eAD9083C756Cc2',
        ],
        42161 => [ // Arbitrum
            'router' => '0x8cFe327CEc66d1C090Dd72bd0FF11d690C33a2Eb',
            'factory' => '0x02a84c1b3BBD7401a5f7fa98a384EBC70bB5749E',
            'weth' => '0x82aF49447D8a07e3bd95BD0d56f35241523fBab1',
        ],
    ];

    public function getName(): string
    {
        return 'PancakeSwap';
    }
}
