<?php

namespace Modules\Web3Wallet\Services;

use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Models\Token;
use Modules\Web3Wallet\Models\Transaction;
use Modules\Web3Wallet\Models\Wallet;
use Modules\Web3Wallet\Enums\TransactionStatus;
use Modules\Web3Wallet\Enums\TransactionType;
use Modules\Web3Wallet\Services\Chains\ChainAdapterFactory;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransferRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\TokenTransferRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionStatusEnum;

class TransactionService
{
    protected WalletService $walletService;

    public function __construct(WalletService $walletService)
    {
        $this->walletService = $walletService;
    }

    /**
     * 发送原生币转账
     */
    public function transfer(
        Wallet $wallet,
        Chain $chain,
        string $toAddress,
        string $amount,
        array $options = []
    ): Transaction {
        $adapter = ChainAdapterFactory::make($chain);

        // 验证地址
        if (!$adapter->isValidAddress($toAddress)) {
            throw new \Exception('无效的接收地址');
        }

        // 获取私钥
        $privateKey = $this->walletService->getPrivateKey($wallet);

        // 估算费用
        $feeEstimate = $adapter->estimateFee($wallet->address, $toAddress, $amount);

        // 创建交易记录
        $transaction = Transaction::create([
            'wallet_id' => $wallet->id,
            'chain_id' => $chain->id,
            'token_id' => null,
            'type' => TransactionType::TRANSFER,
            'status' => TransactionStatus::PENDING,
            'from_address' => $wallet->address,
            'to_address' => $toAddress,
            'amount' => $amount,
            'gas_price' => $feeEstimate->gasPrice ?? '0',
            'gas_limit' => $feeEstimate->gasLimit ?? '0',
            'fee' => $feeEstimate->fee ?? '0',
            'metadata' => $options['metadata'] ?? null,
        ]);

        try {
            // 构建转账请求
            $request = new TransferRequest(
                privateKey: $privateKey,
                toAddress: $toAddress,
                amount: $amount,
                memo: $options['memo'] ?? null,
                gasPrice: $options['gas_price'] ?? null,
                gasLimit: $options['gas_limit'] ?? null,
                maxFeePerGas: $options['max_fee_per_gas'] ?? null,
                maxPriorityFeePerGas: $options['max_priority_fee_per_gas'] ?? null,
                nonce: $options['nonce'] ?? null,
            );

            // 发送交易
            $txHash = $adapter->transfer($request);

            // 更新交易记录
            $transaction->update([
                'tx_hash' => $txHash,
                'status' => TransactionStatus::SUBMITTED,
                'submitted_at' => now(),
            ]);

        } catch (\Exception $e) {
            $transaction->update([
                'status' => TransactionStatus::FAILED,
                'error_message' => $e->getMessage(),
            ]);
            throw $e;
        }

        return $transaction;
    }

    /**
     * 发送代币转账
     */
    public function transferToken(
        Wallet $wallet,
        Chain $chain,
        Token $token,
        string $toAddress,
        string $amount,
        array $options = []
    ): Transaction {
        $adapter = ChainAdapterFactory::make($chain);

        // 验证地址
        if (!$adapter->isValidAddress($toAddress)) {
            throw new \Exception('无效的接收地址');
        }

        // 获取私钥
        $privateKey = $this->walletService->getPrivateKey($wallet);

        // 估算费用
        $feeEstimate = $adapter->estimateFee($wallet->address, $toAddress, $amount, $token->contract_address);

        // 创建交易记录
        $transaction = Transaction::create([
            'wallet_id' => $wallet->id,
            'chain_id' => $chain->id,
            'token_id' => $token->id,
            'type' => TransactionType::TOKEN_TRANSFER,
            'status' => TransactionStatus::PENDING,
            'from_address' => $wallet->address,
            'to_address' => $toAddress,
            'amount' => $amount,
            'gas_price' => $feeEstimate->gasPrice ?? '0',
            'gas_limit' => $feeEstimate->gasLimit ?? '0',
            'fee' => $feeEstimate->fee ?? '0',
            'metadata' => $options['metadata'] ?? null,
        ]);

        try {
            // 构建代币转账请求
            $request = new TokenTransferRequest(
                privateKey: $privateKey,
                toAddress: $toAddress,
                contractAddress: $token->contract_address,
                amount: $amount,
                decimals: $token->decimals,
                gasPrice: $options['gas_price'] ?? null,
                gasLimit: $options['gas_limit'] ?? null,
                maxFeePerGas: $options['max_fee_per_gas'] ?? null,
                maxPriorityFeePerGas: $options['max_priority_fee_per_gas'] ?? null,
                nonce: $options['nonce'] ?? null,
            );

            // 发送代币转账
            $txHash = $adapter->transferToken($request);

            // 更新交易记录
            $transaction->update([
                'tx_hash' => $txHash,
                'status' => TransactionStatus::SUBMITTED,
                'submitted_at' => now(),
            ]);

        } catch (\Exception $e) {
            $transaction->update([
                'status' => TransactionStatus::FAILED,
                'error_message' => $e->getMessage(),
            ]);
            throw $e;
        }

        return $transaction;
    }

    /**
     * 执行合约调用
     */
    public function executeContract(
        Wallet $wallet,
        Chain $chain,
        string $contractAddress,
        array $abi,
        string $method,
        array $params = [],
        string $value = '0',
        array $options = []
    ): Transaction {
        $adapter = ChainAdapterFactory::make($chain);

        // 获取私钥
        $privateKey = $this->walletService->getPrivateKey($wallet);

        // 创建交易记录
        $transaction = Transaction::create([
            'wallet_id' => $wallet->id,
            'chain_id' => $chain->id,
            'type' => TransactionType::CONTRACT_CALL,
            'status' => TransactionStatus::PENDING,
            'from_address' => $wallet->address,
            'to_address' => $contractAddress,
            'amount' => $value,
            'input_data' => $method,
            'metadata' => array_merge($options['metadata'] ?? [], [
                'method' => $method,
                'params' => $params,
            ]),
        ]);

        try {
            // 获取合约实例并执行
            $contract = $adapter->contract($contractAddress, $abi);
            $txHash = $contract->execute(
                $method,
                $params,
                $privateKey,
                $value,
                $options['gas_limit'] ?? null,
                $options['gas_price'] ?? null
            );

            // 更新交易记录
            $transaction->update([
                'tx_hash' => $txHash,
                'status' => TransactionStatus::SUBMITTED,
                'submitted_at' => now(),
            ]);

        } catch (\Exception $e) {
            $transaction->update([
                'status' => TransactionStatus::FAILED,
                'error_message' => $e->getMessage(),
            ]);
            throw $e;
        }

        return $transaction;
    }

    /**
     * 检查交易状态
     */
    public function checkTransactionStatus(Transaction $transaction): Transaction
    {
        if (!$transaction->tx_hash) {
            return $transaction;
        }

        $chain = $transaction->chain;
        $adapter = ChainAdapterFactory::make($chain);

        $statusData = $adapter->getTransactionStatus($transaction->tx_hash);
        $requiredConfirmations = config('web3wallet.confirmations.required', 12);

        $updateData = [
            'confirmations' => $statusData->confirmations,
        ];

        if ($statusData->blockNumber) {
            $updateData['block_number'] = $statusData->blockNumber;
        }

        if ($statusData->fee) {
            $updateData['fee'] = $statusData->fee;
        }

        switch ($statusData->status) {
            case TransactionStatusEnum::CONFIRMED:
                if ($statusData->confirmations >= $requiredConfirmations) {
                    $updateData['status'] = TransactionStatus::CONFIRMED;
                    $updateData['confirmed_at'] = now();
                } else {
                    $updateData['status'] = TransactionStatus::CONFIRMING;
                }
                break;

            case TransactionStatusEnum::FAILED:
                $updateData['status'] = TransactionStatus::FAILED;
                $updateData['error_message'] = $statusData->error ?? '交易执行失败';
                break;

            case TransactionStatusEnum::PENDING:
            default:
                // 保持当前状态
                break;
        }

        $transaction->update($updateData);

        return $transaction->fresh();
    }

    /**
     * 批量检查待确认交易
     */
    public function checkPendingTransactions(): int
    {
        $transactions = Transaction::pending()
            ->whereNotNull('tx_hash')
            ->get();

        $count = 0;
        foreach ($transactions as $transaction) {
            try {
                $this->checkTransactionStatus($transaction);
                $count++;
            } catch (\Exception $e) {
                \Log::error('检查交易状态失败', [
                    'transaction_id' => $transaction->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $count;
    }

    /**
     * 获取交易详情
     */
    public function getTransactionDetails(Transaction $transaction): array
    {
        $chain = $transaction->chain;
        $adapter = ChainAdapterFactory::make($chain);

        $onChainTx = $adapter->getTransaction($transaction->tx_hash);
        $status = $adapter->getTransactionStatus($transaction->tx_hash);

        return [
            'transaction' => $transaction,
            'on_chain' => $onChainTx,
            'status' => $status,
            'explorer_url' => $chain->getExplorerTxUrl($transaction->tx_hash),
        ];
    }

    /**
     * 估算交易费用
     */
    public function estimateFee(
        Chain $chain,
        string $fromAddress,
        string $toAddress,
        string $amount,
        ?string $contractAddress = null
    ): array {
        $adapter = ChainAdapterFactory::make($chain);
        $feeEstimate = $adapter->estimateFee($fromAddress, $toAddress, $amount, $contractAddress);

        return [
            'fee' => $feeEstimate->fee,
            'fee_formatted' => $feeEstimate->feeFormatted,
            'gas_price' => $feeEstimate->gasPrice,
            'gas_limit' => $feeEstimate->gasLimit,
            'max_fee_per_gas' => $feeEstimate->maxFeePerGas,
            'max_priority_fee_per_gas' => $feeEstimate->maxPriorityFeePerGas,
            'extra' => $feeEstimate->extra,
        ];
    }

    /**
     * 获取钱包交易历史
     */
    public function getTransactionHistory(
        Wallet $wallet,
        ?int $chainId = null,
        ?string $type = null,
        int $page = 1,
        int $perPage = 20
    ) {
        $query = Transaction::forWallet($wallet->id)
            ->with(['chain', 'token'])
            ->orderBy('created_at', 'desc');

        if ($chainId) {
            $query->onChain($chainId);
        }

        if ($type) {
            $query->where('type', $type);
        }

        return $query->paginate($perPage, ['*'], 'page', $page);
    }
}
