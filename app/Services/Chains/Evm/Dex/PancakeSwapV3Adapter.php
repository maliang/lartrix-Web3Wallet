<?php

namespace Modules\Web3Wallet\Services\Chains\Evm\Dex;

/**
 * PancakeSwap V3 适配器
 *
 * 继承 Uniswap V3，仅覆盖合约地址
 */
class PancakeSwapV3Adapter extends UniswapV3Adapter
{
    // PancakeSwap V3 合约地址
    protected const DEFAULT_ADDRESSES = [
        56 => [ // BSC Mainnet
            'router' => '0x13f4EA83D0bd40E75C8222255bc855a974568Dd4',
            'factory' => '0x0BFbCF9fa4f9C56B0F40a671Ad40E0805A091865',
            'quoter' => '0xB048Bbc1Ee6b733FFfCFb9e9CeF7375518e25997',
            'positionManager' => '0x46A15B0b27311cedF172AB29E4f4766fbE7F4364',
            'weth' => '0xbb4CdB9CBd36B01bD1cBaEBF2De08d9173bc095c', // WBNB
        ],
        97 => [ // BSC Testnet
            'router' => '0x1b81D678ffb9C0263b24A97847620C99d213eB14',
            'factory' => '0x0BFbCF9fa4f9C56B0F40a671Ad40E0805A091865',
            'quoter' => '0xbC203d7f83677c7ed3F7acEc959963E7F4ECC5C2',
            'positionManager' => '0x427bF5b37357632377eCbEC9de3626C71A5396c1',
            'weth' => '0xae13d989daC2f0dEbFf460aC112a837C89BAa7cd', // WBNB
        ],
        1 => [ // Ethereum Mainnet
            'router' => '0x13f4EA83D0bd40E75C8222255bc855a974568Dd4',
            'factory' => '0x0BFbCF9fa4f9C56B0F40a671Ad40E0805A091865',
            'quoter' => '0xB048Bbc1Ee6b733FFfCFb9e9CeF7375518e25997',
            'positionManager' => '0x46A15B0b27311cedF172AB29E4f4766fbE7F4364',
            'weth' => '0xC02aaA39b223FE8D0A0e5C4F27eAD9083C756Cc2',
        ],
        42161 => [ // Arbitrum
            'router' => '0x32226588378236Fd0c7c4053999F88aC0e5cAc77',
            'factory' => '0x0BFbCF9fa4f9C56B0F40a671Ad40E0805A091865',
            'quoter' => '0xB048Bbc1Ee6b733FFfCFb9e9CeF7375518e25997',
            'positionManager' => '0x46A15B0b27311cedF172AB29E4f4766fbE7F4364',
            'weth' => '0x82aF49447D8a07e3bd95BD0d56f35241523fBab1',
        ],
        324 => [ // zkSync Era
            'router' => '0xD70C70AD87aa8D45b8D59600342FB3AEe76E3c68',
            'factory' => '0x1BB72E0CbbEA93c08f535fc7856E0338D7F7a8aB',
            'quoter' => '0x3d146FcE6c1006857750cBe8aF44f76a28041CCc',
            'positionManager' => '0xa815e2eD7f7d5B0c49fda367F249232a1B9D2883',
            'weth' => '0x5AEa5775959fBC2557Cc8789bC1bf90A239D9a91',
        ],
        8453 => [ // Base
            'router' => '0x678Aa4bF4E210cf2166753e054d5b7c31cc7fa86',
            'factory' => '0x0BFbCF9fa4f9C56B0F40a671Ad40E0805A091865',
            'quoter' => '0xB048Bbc1Ee6b733FFfCFb9e9CeF7375518e25997',
            'positionManager' => '0x46A15B0b27311cedF172AB29E4f4766fbE7F4364',
            'weth' => '0x4200000000000000000000000000000000000006',
        ],
    ];

    // PancakeSwap V3 费率等级
    public const FEE_TIERS = [100, 500, 2500, 10000]; // 0.01%, 0.05%, 0.25%, 1%

    public function getName(): string
    {
        return 'PancakeSwap';
    }
}
