<?php

namespace Modules\Web3Wallet\Services\Chains\Contracts;

use Modules\Web3Wallet\Services\Chains\DataObjects\DecodedInput;
use Modules\Web3Wallet\Services\Chains\DataObjects\DecodedTransaction;

interface ContractInterface
{
    /**
     * 只读调用合约方法
     */
    public function call(string $method, array $params = []): mixed;

    /**
     * 执行合约方法（需签名）
     */
    public function execute(string $privateKey, string $method, array $params = [], array $options = []): string;

    /**
     * 订阅事件
     */
    public function subscribeEvents(array $eventNames, callable $callback): void;

    /**
     * 获取历史事件
     */
    public function getEvents(string $eventName, int $fromBlock, ?int $toBlock = null): array;

    /**
     * 解码交易
     */
    public function decodeTransaction(string $txHash): DecodedTransaction;

    /**
     * 解码 input data
     */
    public function decodeInput(string $inputData): DecodedInput;

    /**
     * 获取合约地址
     */
    public function getAddress(): string;

    /**
     * 获取合约 ABI
     */
    public function getAbi(): array;
}
