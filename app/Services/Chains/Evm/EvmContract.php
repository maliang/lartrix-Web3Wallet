<?php

namespace Modules\Web3Wallet\Services\Chains\Evm;

use Modules\Web3Wallet\Services\Chains\Contracts\ContractInterface;
use Modules\Web3Wallet\Services\Chains\Core\Abi\AbiDecoder;
use Modules\Web3Wallet\Services\Chains\Core\Abi\AbiEncoder;
use Modules\Web3Wallet\Services\Chains\Core\Abi\EventParser;
use Modules\Web3Wallet\Services\Chains\Core\Abi\TransactionDecoder;
use Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer;
use Modules\Web3Wallet\Services\Chains\DataObjects\DecodedInput;
use Modules\Web3Wallet\Services\Chains\DataObjects\DecodedTransaction;

class EvmContract implements ContractInterface
{
    private EvmAdapter $adapter;
    private string $address;
    private array $abi;
    private array $functions = [];
    private EventParser $eventParser;
    private TransactionDecoder $txDecoder;

    public function __construct(EvmAdapter $adapter, string $address, array $abi)
    {
        $this->adapter = $adapter;
        $this->address = $address;
        $this->abi = $abi;
        $this->eventParser = new EventParser($abi);
        $this->txDecoder = new TransactionDecoder($abi);

        foreach ($abi as $item) {
            if (($item['type'] ?? '') === 'function') {
                $this->functions[$item['name']] = $item;
            }
        }
    }

    public function call(string $method, array $params = []): mixed
    {
        $function = $this->functions[$method] ?? null;
        if ($function === null) {
            throw new \InvalidArgumentException("Function not found: {$method}");
        }

        $inputTypes = array_column($function['inputs'] ?? [], 'type');
        $data = '0x' . AbiEncoder::encodeFunctionCall($method, $inputTypes, $params);

        $result = $this->adapter->getRpc()->call('eth_call', [
            [
                'to' => $this->address,
                'data' => $data,
            ],
            'latest',
        ]);

        $outputTypes = array_column($function['outputs'] ?? [], 'type');
        if (empty($outputTypes)) {
            return null;
        }

        $decoded = AbiDecoder::decodeParameters($outputTypes, $result);

        return count($decoded) === 1 ? $decoded[0] : $decoded;
    }

    public function execute(string $privateKey, string $method, array $params = [], array $options = []): string
    {
        $function = $this->functions[$method] ?? null;
        if ($function === null) {
            throw new \InvalidArgumentException("Function not found: {$method}");
        }

        $signer = new Secp256k1Signer($privateKey);
        $from = $signer->getAddress();

        $inputTypes = array_column($function['inputs'] ?? [], 'type');
        $data = '0x' . AbiEncoder::encodeFunctionCall($method, $inputTypes, $params);

        $nonce = $options['nonce'] ?? $this->adapter->getNonce($from);
        $gasPrice = $options['gasPrice'] ?? $this->adapter->getGasPrice();
        $gasLimit = $options['gasLimit'] ?? $this->adapter->estimateGas($from, $this->address, '0', $data);
        $value = $options['value'] ?? '0';

        $tx = (new EvmTransaction($this->adapter->getChainId()))
            ->setNonce($nonce)
            ->setGasPrice($gasPrice)
            ->setGasLimit($gasLimit)
            ->setTo($this->address)
            ->setValue($value)
            ->setData($data);

        if (isset($options['maxFeePerGas'])) {
            $tx->setMaxFeePerGas($options['maxFeePerGas'])
               ->setMaxPriorityFeePerGas($options['maxPriorityFeePerGas'] ?? '1500000000');
        }

        $signedTx = $tx->sign($signer);

        return $this->adapter->getRpc()->call('eth_sendRawTransaction', [$signedTx]);
    }

    public function subscribeEvents(array $eventNames, callable $callback): void
    {
        throw new \RuntimeException('Event subscription requires WebSocket. Use getEvents() for polling.');
    }

    public function getEvents(string $eventName, int $fromBlock, ?int $toBlock = null): array
    {
        $topic = $this->eventParser->getEventTopic($eventName);
        if ($topic === null) {
            throw new \InvalidArgumentException("Event not found: {$eventName}");
        }

        $params = [
            'address' => $this->address,
            'topics' => [$topic],
            'fromBlock' => '0x' . dechex($fromBlock),
            'toBlock' => $toBlock !== null ? '0x' . dechex($toBlock) : 'latest',
        ];

        $logs = $this->adapter->getRpc()->call('eth_getLogs', [$params]);

        $events = [];
        foreach ($logs as $log) {
            $parsed = $this->eventParser->parseLog($log);
            if ($parsed !== null) {
                $events[] = array_merge($parsed, [
                    'blockNumber' => hexdec($log['blockNumber']),
                    'transactionHash' => $log['transactionHash'],
                    'logIndex' => hexdec($log['logIndex']),
                ]);
            }
        }

        return $events;
    }

    public function decodeTransaction(string $txHash): DecodedTransaction
    {
        $tx = $this->adapter->getTransaction($txHash);
        if ($tx === null) {
            throw new \InvalidArgumentException("Transaction not found: {$txHash}");
        }

        $input = $tx->input ? $this->txDecoder->decodeInput($tx->input) : null;

        // 获取交易事件
        $receipt = $this->adapter->getRpc()->call('eth_getTransactionReceipt', [$txHash]);
        $events = [];

        if ($receipt !== null && isset($receipt['logs'])) {
            foreach ($receipt['logs'] as $log) {
                $parsed = $this->eventParser->parseLog($log);
                if ($parsed !== null) {
                    $events[] = $parsed;
                }
            }
        }

        return new DecodedTransaction(
            hash: $txHash,
            input: $input,
            events: $events,
            transaction: $tx,
        );
    }

    public function decodeInput(string $inputData): DecodedInput
    {
        $decoded = $this->txDecoder->decodeInput($inputData);
        if ($decoded === null) {
            throw new \InvalidArgumentException("Could not decode input data");
        }
        return $decoded;
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    public function getAbi(): array
    {
        return $this->abi;
    }
}
