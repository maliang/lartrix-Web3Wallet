<?php

namespace Modules\Web3Wallet\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Lartrix\Models\Menu;
use Lartrix\Models\Permission;
use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Models\Token;

class Install extends Command
{
    protected $signature = 'web3wallet:install
                            {--seed : 运行 Seeder 初始化预置数据}
                            {--force : 强制执行，跳过确认}';

    protected $description = '安装 Web3Wallet 模块';

    public function handle(): int
    {
        $this->info('Installing Web3Wallet module...');
        $this->line('');

        // 1. 运行迁移
        $this->info('Step 1: Running migrations...');
        Artisan::call('migrate', [
            '--path' => 'Modules/Web3Wallet/database/migrations',
            '--force' => $this->option('force'),
        ]);
        $this->line(Artisan::output());

        // 2. 发布配置文件
        $this->info('Step 2: Publishing config...');
        Artisan::call('vendor:publish', [
            '--tag' => 'web3wallet-config',
            '--force' => $this->option('force'),
        ]);
        $this->line('  Config published.');

        // 3. 创建权限
        $this->info('Step 3: Creating permissions...');
        $this->createPermissions();

        // 4. 创建菜单
        $this->info('Step 4: Creating menus...');
        $this->createMenus();

        // 5. 初始化预置链
        if ($this->option('seed') || (!$this->option('force') && $this->confirm('Initialize preset chains?', true))) {
            $this->info('Step 5: Seeding preset chains...');
            $this->seedChains();
        } else {
            $this->line('Step 5: Skipping preset chains.');
        }

        $this->line('');
        $this->info('Web3Wallet module installed successfully!');
        $this->line('');
        $this->warn('Important: Set WEB3WALLET_ENCRYPTION_KEY in your .env file for production!');

        return self::SUCCESS;
    }

    protected function createPermissions(): void
    {
        $guard = config('lartrix.guard', 'admin');

        $permissions = [
            // 钱包管理
            ['name' => 'web3wallet', 'title' => 'Web3钱包', 'module' => 'web3wallet', 'sort' => 1],
            ['name' => 'web3wallet.chain', 'title' => '链管理', 'module' => 'web3wallet', 'parent' => 'web3wallet', 'sort' => 1],
            ['name' => 'web3wallet.chain.list', 'title' => '链列表', 'module' => 'web3wallet', 'parent' => 'web3wallet.chain', 'sort' => 1],
            ['name' => 'web3wallet.chain.create', 'title' => '创建链', 'module' => 'web3wallet', 'parent' => 'web3wallet.chain', 'sort' => 2],
            ['name' => 'web3wallet.chain.update', 'title' => '编辑链', 'module' => 'web3wallet', 'parent' => 'web3wallet.chain', 'sort' => 3],
            ['name' => 'web3wallet.chain.delete', 'title' => '删除链', 'module' => 'web3wallet', 'parent' => 'web3wallet.chain', 'sort' => 4],

            // 钱包管理
            ['name' => 'web3wallet.wallet', 'title' => '钱包管理', 'module' => 'web3wallet', 'parent' => 'web3wallet', 'sort' => 2],
            ['name' => 'web3wallet.wallet.list', 'title' => '钱包列表', 'module' => 'web3wallet', 'parent' => 'web3wallet.wallet', 'sort' => 1],
            ['name' => 'web3wallet.wallet.create', 'title' => '创建钱包', 'module' => 'web3wallet', 'parent' => 'web3wallet.wallet', 'sort' => 2],
            ['name' => 'web3wallet.wallet.update', 'title' => '编辑钱包', 'module' => 'web3wallet', 'parent' => 'web3wallet.wallet', 'sort' => 3],
            ['name' => 'web3wallet.wallet.delete', 'title' => '删除钱包', 'module' => 'web3wallet', 'parent' => 'web3wallet.wallet', 'sort' => 4],
            ['name' => 'web3wallet.wallet.sync', 'title' => '同步余额', 'module' => 'web3wallet', 'parent' => 'web3wallet.wallet', 'sort' => 5],
            ['name' => 'web3wallet.wallet.export', 'title' => '导出私钥', 'module' => 'web3wallet', 'parent' => 'web3wallet.wallet', 'sort' => 6],

            // 代币管理
            ['name' => 'web3wallet.token', 'title' => '代币管理', 'module' => 'web3wallet', 'parent' => 'web3wallet', 'sort' => 3],
            ['name' => 'web3wallet.token.list', 'title' => '代币列表', 'module' => 'web3wallet', 'parent' => 'web3wallet.token', 'sort' => 1],
            ['name' => 'web3wallet.token.create', 'title' => '添加代币', 'module' => 'web3wallet', 'parent' => 'web3wallet.token', 'sort' => 2],
            ['name' => 'web3wallet.token.update', 'title' => '编辑代币', 'module' => 'web3wallet', 'parent' => 'web3wallet.token', 'sort' => 3],
            ['name' => 'web3wallet.token.delete', 'title' => '删除代币', 'module' => 'web3wallet', 'parent' => 'web3wallet.token', 'sort' => 4],

            // 交易管理
            ['name' => 'web3wallet.transaction', 'title' => '交易管理', 'module' => 'web3wallet', 'parent' => 'web3wallet', 'sort' => 4],
            ['name' => 'web3wallet.transaction.list', 'title' => '交易列表', 'module' => 'web3wallet', 'parent' => 'web3wallet.transaction', 'sort' => 1],
            ['name' => 'web3wallet.transaction.show', 'title' => '交易详情', 'module' => 'web3wallet', 'parent' => 'web3wallet.transaction', 'sort' => 2],
            ['name' => 'web3wallet.transaction.send', 'title' => '发送交易', 'module' => 'web3wallet', 'parent' => 'web3wallet.transaction', 'sort' => 3],
        ];

        $parentIds = [];
        $count = 0;

        foreach ($permissions as $permission) {
            $parentName = $permission['parent'] ?? null;
            unset($permission['parent']);

            $permission['guard_name'] = $guard;
            if ($parentName && isset($parentIds[$parentName])) {
                $permission['parent_id'] = $parentIds[$parentName];
            }

            $created = Permission::firstOrCreate(
                ['name' => $permission['name'], 'guard_name' => $guard],
                $permission
            );

            $parentIds[$permission['name']] = $created->id;
            if ($created->wasRecentlyCreated) {
                $count++;
            }
        }

        $this->line("  Created {$count} permissions.");
    }

    protected function createMenus(): void
    {
        $guard = config('lartrix.guard', 'admin');
        $apiPrefix = '/' . ltrim(config('lartrix.api_prefix', 'api/admin'), '/');

        // Web3钱包父菜单
        $walletMenu = Menu::firstOrCreate(
            ['name' => 'web3wallet', 'guard_name' => $guard],
            [
                'guard_name' => $guard,
                'parent_id' => null,
                'name' => 'web3wallet',
                'path' => '/web3wallet',
                'redirect' => '/web3wallet/wallet',
                'title' => 'Web3钱包',
                'icon' => 'mdi:wallet',
                'order' => 60,
                'keep_alive' => true,
                'use_json_renderer' => false,
            ]
        );

        $menus = [
            ['name' => 'web3wallet.wallet', 'path' => '/web3wallet/wallet', 'title' => '钱包管理', 'icon' => 'mdi:wallet-outline', 'order' => 1, 'schema_source' => $apiPrefix . '/web3wallet/schema/wallet'],
            ['name' => 'web3wallet.chain', 'path' => '/web3wallet/chain', 'title' => '链管理', 'icon' => 'mdi:link-variant', 'order' => 2, 'schema_source' => $apiPrefix . '/web3wallet/schema/chain'],
            ['name' => 'web3wallet.token', 'path' => '/web3wallet/token', 'title' => '代币管理', 'icon' => 'mdi:currency-usd', 'order' => 3, 'schema_source' => $apiPrefix . '/web3wallet/schema/token'],
            ['name' => 'web3wallet.transaction', 'path' => '/web3wallet/transaction', 'title' => '交易记录', 'icon' => 'mdi:swap-horizontal', 'order' => 4, 'schema_source' => $apiPrefix . '/web3wallet/schema/transaction'],
        ];

        $count = $walletMenu->wasRecentlyCreated ? 1 : 0;

        foreach ($menus as $menu) {
            $created = Menu::firstOrCreate(
                ['name' => $menu['name'], 'guard_name' => $guard],
                array_merge($menu, [
                    'guard_name' => $guard,
                    'parent_id' => $walletMenu->id,
                    'keep_alive' => true,
                    'use_json_renderer' => true,
                ])
            );
            if ($created->wasRecentlyCreated) {
                $count++;
            }
        }

        $this->line("  Created {$count} menus.");
    }

    protected function seedChains(): void
    {
        $chains = config('web3wallet.chains', []);
        $count = 0;

        foreach ($chains as $slug => $chainConfig) {
            $chain = Chain::firstOrCreate(
                ['slug' => $slug],
                [
                    'slug' => $slug,
                    'name' => $chainConfig['name'],
                    'type' => $chainConfig['type'],
                    'chain_id' => $chainConfig['chain_id'],
                    'symbol' => $chainConfig['symbol'],
                    'decimals' => $chainConfig['decimals'],
                    'rpc_url' => $chainConfig['rpc_url'],
                    'explorer_url' => $chainConfig['explorer_url'] ?? null,
                    'is_testnet' => false,
                    'is_active' => true,
                    'sort' => $count,
                ]
            );

            if ($chain->wasRecentlyCreated) {
                $count++;

                // 为每条链创建原生币代币记录
                Token::firstOrCreate(
                    ['chain_id' => $chain->id, 'contract_address' => '0x0000000000000000000000000000000000000000'],
                    [
                        'chain_id' => $chain->id,
                        'contract_address' => '0x0000000000000000000000000000000000000000',
                        'symbol' => $chainConfig['symbol'],
                        'name' => $chainConfig['symbol'],
                        'decimals' => $chainConfig['decimals'],
                        'is_native' => true,
                        'is_active' => true,
                        'sort' => 0,
                    ]
                );
            }
        }

        $this->line("  Created {$count} chains.");
    }
}
