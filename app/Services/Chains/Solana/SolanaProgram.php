<?php

namespace Modules\Web3Wallet\Services\Chains\Solana;

use Modules\Web3Wallet\Services\Chains\Contracts\ContractInterface;
use Modules\Web3Wallet\Services\Chains\DataObjects\DecodedInput;
use Modules\Web3Wallet\Services\Chains\DataObjects\DecodedTransaction;

/**
 * Solana Program 交互
 * 
 * 注意：Solana 的 Program 与 EVM 的智能合约不同，
 * 没有 ABI 概念，需要根据具体 Program 实现交互逻辑
 */
class SolanaProgram implements ContractInterface
{
    private SolanaAdapter $adapter;
    private string $programId;

    public function __construct(SolanaAdapter $adapter, string $programId)
    {
        $this->adapter = $adapter;
        $this->programId = $programId;
    }

    public function call(string $method, array $params = []): mixed
    {
        // Solana Program 没有通用的 call 方法
        // 需要根据具体 Program 实现
        throw new \RuntimeException(
            'Solana programs do not support generic call. ' .
            'Use program-specific methods or simulate transaction.'
        );
    }

    public function execute(string $privateKey, string $method, array $params = [], array $options = []): string
    {
        // 需要根据具体 Program 构建指令
        throw new \RuntimeException(
            'Solana programs require program-specific instruction building. ' .
            'Use SolanaAdapter with custom instructions.'
        );
    }

    public function subscribeEvents(array $eventNames, callable $callback): void
    {
        throw new \RuntimeException('Solana event subscription not implemented');
    }

    public function getEvents(string $eventName, int $fromBlock, ?int $toBlock = null): array
    {
        // 可以通过 getSignaturesForAddress 获取 Program 相关交易
        $result = $this->adapter->getRpc()->call('getSignaturesForAddress', [
            $this->programId,
            [
                'limit' => 100,
            ],
        ]);

        return $result ?? [];
    }

    public function decodeTransaction(string $txHash): DecodedTransaction
    {
        $tx = $this->adapter->getTransaction($txHash);
        if ($tx === null) {
            throw new \InvalidArgumentException("Transaction not found: {$txHash}");
        }

        return new DecodedTransaction(
            hash: $txHash,
            input: null,
            events: [],
            transaction: $tx,
        );
    }

    public function decodeInput(string $inputData): DecodedInput
    {
        throw new \RuntimeException('Solana instruction decoding requires program-specific logic');
    }

    public function getAddress(): string
    {
        return $this->programId;
    }

    public function getAbi(): array
    {
        // Solana 没有 ABI 概念
        return [];
    }

    /**
     * 获取 Program 账户
     */
    public function getProgramAccounts(array $filters = []): array
    {
        $result = $this->adapter->getRpc()->call('getProgramAccounts', [
            $this->programId,
            [
                'encoding' => 'base64',
                'filters' => $filters,
            ],
        ]);

        return $result ?? [];
    }

    /**
     * 获取账户信息
     */
    public function getAccountInfo(string $address): ?array
    {
        $result = $this->adapter->getRpc()->call('getAccountInfo', [
            $address,
            ['encoding' => 'base64'],
        ]);

        return $result['value'] ?? null;
    }
}
