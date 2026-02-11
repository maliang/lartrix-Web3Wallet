<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 链配置表
        Schema::create('w3_chains', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 50)->unique()->comment('链标识');
            $table->string('name', 100)->comment('链名称');
            $table->string('type', 20)->default('evm')->comment('链类型: evm, tron, solana');
            $table->unsignedInteger('chain_id')->default(0)->comment('链ID');
            $table->string('symbol', 20)->comment('原生币符号');
            $table->unsignedTinyInteger('decimals')->default(18)->comment('原生币精度');
            $table->string('rpc_url', 500)->comment('RPC 地址');
            $table->string('rpc_url_backup', 500)->nullable()->comment('备用 RPC 地址');
            $table->string('explorer_url', 255)->nullable()->comment('区块浏览器地址');
            $table->string('explorer_api_url', 255)->nullable()->comment('区块浏览器 API 地址');
            $table->string('explorer_api_key', 255)->nullable()->comment('区块浏览器 API Key');
            $table->string('icon', 255)->nullable()->comment('图标');
            $table->boolean('is_testnet')->default(false)->comment('是否测试网');
            $table->boolean('is_active')->default(true)->comment('是否启用');
            $table->unsignedInteger('sort')->default(0)->comment('排序');
            $table->timestamps();
        });

        // 钱包表
        Schema::create('w3_wallets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->comment('关联用户ID');
            $table->string('type', 20)->default('user')->comment('钱包类型: platform, user, hot, cold');
            $table->string('name', 100)->nullable()->comment('钱包名称');
            $table->string('address', 100)->comment('钱包地址');
            $table->text('encrypted_private_key')->nullable()->comment('加密后的私钥');
            $table->text('encrypted_mnemonic')->nullable()->comment('加密后的助记词');
            $table->string('derivation_path', 100)->nullable()->comment('派生路径');
            $table->boolean('is_imported')->default(false)->comment('是否导入钱包');
            $table->boolean('is_active')->default(true)->comment('是否启用');
            $table->json('metadata')->nullable()->comment('元数据');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['address']);
            $table->index(['user_id']);
            $table->index(['type']);
        });

        // 代币表
        Schema::create('w3_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('chain_id')->comment('所属链ID');
            $table->string('contract_address', 100)->comment('合约地址');
            $table->string('symbol', 50)->comment('代币符号');
            $table->string('name', 100)->comment('代币名称');
            $table->unsignedTinyInteger('decimals')->default(18)->comment('精度');
            $table->string('icon', 255)->nullable()->comment('图标');
            $table->decimal('price_usd', 30, 10)->default(0)->comment('USD 价格');
            $table->boolean('is_native')->default(false)->comment('是否原生币');
            $table->boolean('is_active')->default(true)->comment('是否启用');
            $table->unsignedInteger('sort')->default(0)->comment('排序');
            $table->timestamps();

            $table->unique(['chain_id', 'contract_address']);
            $table->index(['symbol']);
            $table->foreign('chain_id')->references('id')->on('w3_chains')->onDelete('cascade');
        });

        // 钱包余额表
        Schema::create('w3_wallet_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wallet_id')->comment('钱包ID');
            $table->unsignedBigInteger('chain_id')->comment('链ID');
            $table->unsignedBigInteger('token_id')->nullable()->comment('代币ID，null表示原生币');
            $table->decimal('balance', 65, 0)->default(0)->comment('余额（最小单位）');
            $table->decimal('balance_usd', 30, 10)->default(0)->comment('USD 价值');
            $table->timestamp('synced_at')->nullable()->comment('最后同步时间');
            $table->timestamps();

            $table->unique(['wallet_id', 'chain_id', 'token_id']);
            $table->foreign('wallet_id')->references('id')->on('w3_wallets')->onDelete('cascade');
            $table->foreign('chain_id')->references('id')->on('w3_chains')->onDelete('cascade');
            $table->foreign('token_id')->references('id')->on('w3_tokens')->onDelete('cascade');
        });

        // 交易表
        Schema::create('w3_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wallet_id')->comment('钱包ID');
            $table->unsignedBigInteger('chain_id')->comment('链ID');
            $table->unsignedBigInteger('token_id')->nullable()->comment('代币ID');
            $table->string('type', 30)->default('transfer')->comment('交易类型');
            $table->string('status', 20)->default('pending')->comment('状态');
            $table->string('tx_hash', 100)->nullable()->comment('交易哈希');
            $table->string('from_address', 100)->comment('发送地址');
            $table->string('to_address', 100)->comment('接收地址');
            $table->decimal('amount', 65, 0)->default(0)->comment('金额（最小单位）');
            $table->decimal('amount_usd', 30, 10)->default(0)->comment('USD 价值');
            $table->decimal('gas_price', 30, 0)->default(0)->comment('Gas 价格');
            $table->unsignedBigInteger('gas_limit')->default(0)->comment('Gas 限制');
            $table->unsignedBigInteger('gas_used')->default(0)->comment('实际 Gas 消耗');
            $table->decimal('fee', 30, 0)->default(0)->comment('手续费（最小单位）');
            $table->decimal('fee_usd', 30, 10)->default(0)->comment('手续费 USD');
            $table->unsignedBigInteger('nonce')->nullable()->comment('Nonce');
            $table->unsignedBigInteger('block_number')->nullable()->comment('区块号');
            $table->unsignedInteger('confirmations')->default(0)->comment('确认数');
            $table->text('input_data')->nullable()->comment('输入数据');
            $table->json('metadata')->nullable()->comment('元数据');
            $table->string('error_message', 500)->nullable()->comment('错误信息');
            $table->timestamp('submitted_at')->nullable()->comment('提交时间');
            $table->timestamp('confirmed_at')->nullable()->comment('确认时间');
            $table->timestamps();

            $table->unique(['chain_id', 'tx_hash']);
            $table->index(['wallet_id']);
            $table->index(['status']);
            $table->index(['type']);
            $table->index(['from_address']);
            $table->index(['to_address']);
            $table->foreign('wallet_id')->references('id')->on('w3_wallets')->onDelete('cascade');
            $table->foreign('chain_id')->references('id')->on('w3_chains')->onDelete('cascade');
            $table->foreign('token_id')->references('id')->on('w3_tokens')->onDelete('set null');
        });

        // Swap 记录表
        Schema::create('w3_swaps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id')->comment('关联交易ID');
            $table->unsignedBigInteger('wallet_id')->comment('钱包ID');
            $table->unsignedBigInteger('chain_id')->comment('链ID');
            $table->string('dex_name', 50)->comment('DEX 名称');
            $table->string('router_address', 100)->comment('路由合约地址');
            $table->unsignedBigInteger('token_in_id')->nullable()->comment('输入代币ID');
            $table->unsignedBigInteger('token_out_id')->nullable()->comment('输出代币ID');
            $table->string('token_in_address', 100)->comment('输入代币地址');
            $table->string('token_out_address', 100)->comment('输出代币地址');
            $table->decimal('amount_in', 65, 0)->comment('输入金额');
            $table->decimal('amount_out', 65, 0)->comment('输出金额');
            $table->decimal('amount_out_min', 65, 0)->default(0)->comment('最小输出金额');
            $table->decimal('price', 30, 18)->default(0)->comment('成交价格');
            $table->decimal('slippage', 10, 4)->default(0)->comment('滑点');
            $table->json('path')->nullable()->comment('兑换路径');
            $table->timestamps();

            $table->index(['wallet_id']);
            $table->index(['chain_id']);
            $table->foreign('transaction_id')->references('id')->on('w3_transactions')->onDelete('cascade');
            $table->foreign('wallet_id')->references('id')->on('w3_wallets')->onDelete('cascade');
            $table->foreign('chain_id')->references('id')->on('w3_chains')->onDelete('cascade');
        });

        // 授权记录表
        Schema::create('w3_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wallet_id')->comment('钱包ID');
            $table->unsignedBigInteger('chain_id')->comment('链ID');
            $table->unsignedBigInteger('token_id')->comment('代币ID');
            $table->string('spender_address', 100)->comment('被授权地址');
            $table->string('spender_name', 100)->nullable()->comment('被授权名称');
            $table->decimal('allowance', 65, 0)->comment('授权额度');
            $table->boolean('is_unlimited')->default(false)->comment('是否无限授权');
            $table->string('tx_hash', 100)->nullable()->comment('授权交易哈希');
            $table->timestamps();

            $table->unique(['wallet_id', 'chain_id', 'token_id', 'spender_address'], 'w3_approvals_unique');
            $table->foreign('wallet_id')->references('id')->on('w3_wallets')->onDelete('cascade');
            $table->foreign('chain_id')->references('id')->on('w3_chains')->onDelete('cascade');
            $table->foreign('token_id')->references('id')->on('w3_tokens')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('w3_approvals');
        Schema::dropIfExists('w3_swaps');
        Schema::dropIfExists('w3_transactions');
        Schema::dropIfExists('w3_wallet_balances');
        Schema::dropIfExists('w3_tokens');
        Schema::dropIfExists('w3_wallets');
        Schema::dropIfExists('w3_chains');
    }
};
