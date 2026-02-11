<?php

namespace Modules\Web3Wallet\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Web3Wallet\Services\BalanceService;
use Modules\Web3Wallet\Services\TransactionService;
use Modules\Web3Wallet\Services\WalletService;

class Web3WalletServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Web3Wallet';
    protected string $moduleNameLower = 'web3wallet';

    public function boot(): void
    {
        $this->registerConfig();
        $this->registerMigrations();
        $this->registerCommands();
        $this->loadRoutesFrom(module_path($this->moduleName, 'routes/api.php'));
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);

        // 注册服务
        $this->app->singleton(WalletService::class);
        $this->app->singleton(BalanceService::class);

        $this->app->singleton(TransactionService::class, function ($app) {
            return new TransactionService($app->make(WalletService::class));
        });
    }

    protected function registerConfig(): void
    {
        $this->publishes([
            module_path($this->moduleName, 'config/web3wallet.php') => config_path('web3wallet.php'),
        ], 'web3wallet-config');

        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/web3wallet.php'),
            'web3wallet'
        );
    }

    protected function registerMigrations(): void
    {
        $this->loadMigrationsFrom(module_path($this->moduleName, 'database/migrations'));
    }

    protected function registerCommands(): void
    {
        $this->commands([
            \Modules\Web3Wallet\Console\Commands\Install::class,
            \Modules\Web3Wallet\Console\Commands\Uninstall::class,
        ]);
    }

    public function provides(): array
    {
        return [
            WalletService::class,
            BalanceService::class,
            TransactionService::class,
        ];
    }
}
