<?php

return [
    /*
    |--------------------------------------------------------------------------
    | 用户关联配置
    |--------------------------------------------------------------------------
    | 配置钱包关联的用户模型，设为 null 则不关联任何用户表
    |
    | 示例:
    | - 'Modules\Member\Models\Member' (关联会员表)
    | - 'App\Models\User' (关联默认用户表)
    | - null (不关联，仅作为平台钱包使用)
    */
    'user_model' => env('WEB3WALLET_USER_MODEL', 'Modules\\Member\\Models\\Member'),

    /*
    |--------------------------------------------------------------------------
    | 用户外键字段名
    |--------------------------------------------------------------------------
    | 钱包表中关联用户的外键字段名
    */
    'user_foreign_key' => env('WEB3WALLET_USER_FOREIGN_KEY', 'user_id'),

    /*
    |--------------------------------------------------------------------------
    | 加密配置
    |--------------------------------------------------------------------------
    | 私钥加密使用的密钥，务必在生产环境中设置
    */
    'encryption_key' => env('WEB3WALLET_ENCRYPTION_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | 默认链配置
    |--------------------------------------------------------------------------
    */
    'default_chain' => env('WEB3WALLET_DEFAULT_CHAIN', 'ethereum'),

    /*
    |--------------------------------------------------------------------------
    | Gas 配置
    |--------------------------------------------------------------------------
    */
    'gas' => [
        'price_multiplier' => env('WEB3WALLET_GAS_PRICE_MULTIPLIER', 1.1),
        'limit_multiplier' => env('WEB3WALLET_GAS_LIMIT_MULTIPLIER', 1.2),
    ],

    /*
    |--------------------------------------------------------------------------
    | 交易确认配置
    |--------------------------------------------------------------------------
    */
    'confirmations' => [
        'required' => env('WEB3WALLET_CONFIRMATIONS_REQUIRED', 12),
        'timeout' => env('WEB3WALLET_CONFIRMATION_TIMEOUT', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | 预置链配置
    |--------------------------------------------------------------------------
    */
    'chains' => [
        'ethereum' => [
            'name' => 'Ethereum',
            'chain_id' => 1,
            'symbol' => 'ETH',
            'decimals' => 18,
            'rpc_url' => env('WEB3WALLET_ETH_RPC', 'https://eth.llamarpc.com'),
            'explorer_url' => 'https://etherscan.io',
            'type' => 'evm',
        ],
        'bsc' => [
            'name' => 'BNB Smart Chain',
            'chain_id' => 56,
            'symbol' => 'BNB',
            'decimals' => 18,
            'rpc_url' => env('WEB3WALLET_BSC_RPC', 'https://bsc-dataseed.binance.org'),
            'explorer_url' => 'https://bscscan.com',
            'type' => 'evm',
        ],
        'polygon' => [
            'name' => 'Polygon',
            'chain_id' => 137,
            'symbol' => 'MATIC',
            'decimals' => 18,
            'rpc_url' => env('WEB3WALLET_POLYGON_RPC', 'https://polygon-rpc.com'),
            'explorer_url' => 'https://polygonscan.com',
            'type' => 'evm',
        ],
        'arbitrum' => [
            'name' => 'Arbitrum One',
            'chain_id' => 42161,
            'symbol' => 'ETH',
            'decimals' => 18,
            'rpc_url' => env('WEB3WALLET_ARBITRUM_RPC', 'https://arb1.arbitrum.io/rpc'),
            'explorer_url' => 'https://arbiscan.io',
            'type' => 'evm',
        ],
        'tron' => [
            'name' => 'TRON',
            'chain_id' => 0,
            'symbol' => 'TRX',
            'decimals' => 6,
            'rpc_url' => env('WEB3WALLET_TRON_RPC', 'https://api.trongrid.io'),
            'explorer_url' => 'https://tronscan.org',
            'type' => 'tron',
        ],
    ],
];
