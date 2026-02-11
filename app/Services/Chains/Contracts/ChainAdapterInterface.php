<?php

namespace Modules\Web3Wallet\Services\Chains\Contracts;

use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Services\Chains\DataObjects\FeeEstimate;
use Modules\Web3Wallet\Services\Chains\DataObjects\TokenTransferRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionData;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionStatus;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransferRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\WalletData;

interface ChainAdapterInterface
{
    /**
     * 生成新钱包
     */
    public function generateWallet(): WalletData;

    /**
     * 从私钥导入钱包
     */
    public function importFromPrivateKey(string $privateKey): WalletData;

    /**
     * 从助记词导入钱包
     */
    public function importFromMnemonic(string $mnemonic, ?string $derivationPath = null): WalletData;

    /**
     * 验证地址格式
     */
    public function isValidAddress(string $address): bool;

    /**
     * 获取原生币余额
     */
    public function getBalance(string $address): string;

    /**
     * 获取代币余额
     */
    public function getTokenBalance(string $address, string $contractAddress, int $decimals = 18): string;

    /**
     * 发送原生币转账
     */
    public function transfer(TransferRequest $request): string;

    /**
     * 发送代币转账
     */
    public function transferToken(TokenTransferRequest $request): string;

    /**
     * 获取交易详情
     */
    public function getTransaction(string $txHash): ?TransactionData;

    /**
     * 获取交易状态
     */
    public function getTransactionStatus(string $txHash): TransactionStatus;

    /**
     * 估算交易费用
     */
    public function estimateFee(string $from, string $to, string $amount, ?string $contractAddress = null): FeeEstimate;

    /**
     * 获取合约交互实例
     */
    public function contract(string $address, array $abi): ContractInterface;

    /**
     * 获取当前区块号
     */
    public function getBlockNumber(): int;

    /**
     * 获取链 ID
     */
    public function getChainId(): int;

    /**
     * 获取链配置
     */
    public function getChain(): Chain;
}
