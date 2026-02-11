<?php

namespace Modules\Web3Wallet\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Lartrix\Models\Menu;
use Lartrix\Models\Permission;

class Uninstall extends Command
{
    protected $signature = 'web3wallet:uninstall {--force : 强制执行}';
    protected $description = '卸载 Web3Wallet 模块';

    protected array $tables = [
        'w3_approvals',
        'w3_swaps',
        'w3_transactions',
        'w3_wallet_balances',
        'w3_tokens',
        'w3_wallets',
        'w3_chains',
    ];

    protected array $permissionNames = [
        'web3wallet',
        'web3wallet.chain',
        'web3wallet.chain.list',
        'web3wallet.chain.create',
        'web3wallet.chain.update',
        'web3wallet.chain.delete',
        'web3wallet.wallet',
        'web3wallet.wallet.list',
        'web3wallet.wallet.create',
        'web3wallet.wallet.update',
        'web3wallet.wallet.delete',
        'web3wallet.wallet.sync',
        'web3wallet.wallet.export',
        'web3wallet.token',
        'web3wallet.token.list',
        'web3wallet.token.create',
        'web3wallet.token.update',
        'web3wallet.token.delete',
        'web3wallet.transaction',
        'web3wallet.transaction.list',
        'web3wallet.transaction.show',
        'web3wallet.transaction.send',
    ];

    protected array $menuNames = [
        'web3wallet.transaction',
        'web3wallet.token',
        'web3wallet.chain',
        'web3wallet.wallet',
        'web3wallet',
    ];

    public function handle(): int
    {
        $this->warn('Uninstalling Web3Wallet module...');
        $this->line('');

        if (!$this->option('force') && !$this->confirm('This will delete all Web3 wallet data, permissions and menus. Continue?')) {
            return self::SUCCESS;
        }

        // 1. 删除数据库表
        $this->info('Step 1: Dropping tables...');
        Schema::disableForeignKeyConstraints();
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table)) {
                Schema::drop($table);
                $this->line("  Dropped: {$table}");
            }
        }
        Schema::enableForeignKeyConstraints();

        // 2. 删除权限
        $this->info('Step 2: Removing permissions...');
        $this->removePermissions();

        // 3. 删除菜单
        $this->info('Step 3: Removing menus...');
        $this->removeMenus();

        $this->line('');
        $this->info('Web3Wallet module uninstalled successfully!');
        return self::SUCCESS;
    }

    protected function removePermissions(): void
    {
        $guard = config('lartrix.guard', 'admin');
        $count = Permission::where('guard_name', $guard)
            ->whereIn('name', $this->permissionNames)
            ->delete();
        $this->line("  Removed {$count} permissions.");
    }

    protected function removeMenus(): void
    {
        $guard = config('lartrix.guard', 'admin');
        $count = Menu::where('guard_name', $guard)
            ->whereIn('name', $this->menuNames)
            ->delete();
        $this->line("  Removed {$count} menus.");
    }
}
