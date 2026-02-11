<?php

namespace Modules\Web3Wallet\Services\Chains\Tron;

use Modules\Web3Wallet\Services\Chains\Contracts\ContractInterface;
use Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer;
use Modules\Web3Wallet\Services\Chains\Core\Encoding\Base58;
use Modules\Web3Wallet\Services\Chains\DataObjects\DecodedInput;
use Modules\Web3Wallet\Services\Chains\DataObjects\DecodedTransaction;

class TronContract implements ContractInterface
{
    private TronAdapter $adapter;
    private string $address;
    private array $abi;

    public function __construct(TronAdapter $adapter, string $address, array $abi)
    {
        $this->adapter = $adapter;
        $this->address = $address;
        $this->abi = $abi;
    }

    public function call(string $method, array $params = []): mixed
    {
        $function = $this->findFunction($method);
        if ($function === null) {
            throw new \InvalidArgumentException("Function not found: {$method}");
        }

        $parameter = $this->encodeParameters($function['inputs'] ?? [], $params);
        $selector = $this->getFunctionSelector($function);

        $result = $this->adapter->getRpc()->post('/wallet/triggersmartcontract', [
            'owner_address' => $this->addressToHex($this->address),
            'contract_address' => $this->addressToHex($this->address),
            'function_selector' => $selector,
            'parameter' => $parameter,
            'visible' => false,
        ]);

        if (!isset($result['constant_result'][0])) {
            return null;
        }

        return $this->decodeResult($function['outputs'] ?? [], $result['constant_result'][0]);
    }

    public function execute(string $privateKey, string $method, array $params = [], array $options = []): string
    {
        $function = $this->findFunction($method);
        if ($function === null) {
            throw new \InvalidArgumentException("Function not found: {$method}");
        }

        $signer = new Secp256k1Signer($privateKey);
        $fromAddress = $this->getAddressFromSigner($signer);
        $fromHex = $this->addressToHex($fromAddress);

        $parameter = $this->encodeParameters($function['inputs'] ?? [], $params);
        $selector = $this->getFunctionSelector($function);

        $feeLimit = $options['fee_limit'] ?? 100000000;
        $callValue = $options['call_value'] ?? 0;

        $result = $this->adapter->getRpc()->post('/wallet/triggersmartcontract', [
            'owner_address' => $fromHex,
            'contract_address' => $this->addressToHex($this->address),
            'function_selector' => $selector,
            'parameter' => $parameter,
            'fee_limit' => $feeLimit,
            'call_value' => $callValue,
            'visible' => false,
        ]);

        if (!isset($result['transaction']['txID'])) {
            throw new \RuntimeException($result['result']['message'] ?? 'Failed to create transaction');
        }

        // 签名
        $tx = $result['transaction'];
        $signature = $signer->signHash($tx['txID']);
        $tx['signature'] = [ltrim($signature, '0x')];

        // 广播
        $broadcast = $this->adapter->getRpc()->post('/wallet/broadcasttransaction', $tx);

        if (!($broadcast['result'] ?? false)) {
            throw new \RuntimeException($broadcast['message'] ?? 'Broadcast failed');
        }

        return $tx['txID'];
    }

    public function subscribeEvents(array $eventNames, callable $callback): void
    {
        throw new \RuntimeException('Event subscription not supported. Use getEvents() for polling.');
    }

    public function getEvents(string $eventName, int $fromBlock, ?int $toBlock = null): array
    {
        // TRON 事件查询需要使用 TronGrid API
        $result = $this->adapter->getRpc()->get('/v1/contracts/' . $this->address . '/events', [
            'event_name' => $eventName,
            'min_block_timestamp' => $fromBlock,
            'order_by' => 'block_timestamp,asc',
            'limit' => 200,
        ]);

        return $result['data'] ?? [];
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
        throw new \RuntimeException('TRON input decoding not implemented');
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    public function getAbi(): array
    {
        return $this->abi;
    }

    private function findFunction(string $name): ?array
    {
        foreach ($this->abi as $item) {
            if (($item['type'] ?? '') === 'function' && $item['name'] === $name) {
                return $item;
            }
        }
        return null;
    }

    private function getFunctionSelector(array $function): string
    {
        $types = array_column($function['inputs'] ?? [], 'type');
        return $function['name'] . '(' . implode(',', $types) . ')';
    }

    private function encodeParameters(array $inputs, array $params): string
    {
        $encoded = '';
        foreach ($inputs as $i => $input) {
            $value = $params[$i] ?? $params[$input['name']] ?? null;
            $encoded .= $this->encodeValue($input['type'], $value);
        }
        return $encoded;
    }

    private function encodeValue(string $type, mixed $value): string
    {
        if ($type === 'address') {
            $hex = $this->addressToHex($value);
            return str_pad(substr($hex, 2), 64, '0', STR_PAD_LEFT);
        }

        if (str_starts_with($type, 'uint') || str_starts_with($type, 'int')) {
            return str_pad(gmp_strval(gmp_init($value), 16), 64, '0', STR_PAD_LEFT);
        }

        if ($type === 'bool') {
            return str_pad($value ? '1' : '0', 64, '0', STR_PAD_LEFT);
        }

        return str_pad(bin2hex($value), 64, '0', STR_PAD_LEFT);
    }

    private function decodeResult(array $outputs, string $data): mixed
    {
        if (empty($outputs)) {
            return null;
        }

        if (count($outputs) === 1) {
            return $this->decodeValue($outputs[0]['type'], $data);
        }

        $results = [];
        $offset = 0;
        foreach ($outputs as $output) {
            $results[$output['name'] ?? count($results)] = $this->decodeValue(
                $output['type'],
                substr($data, $offset, 64)
            );
            $offset += 64;
        }
        return $results;
    }

    private function decodeValue(string $type, string $data): mixed
    {
        $data = ltrim($data, '0');

        if ($type === 'address') {
            return $this->hexToBase58('41' . substr($data, -40));
        }

        if (str_starts_with($type, 'uint') || str_starts_with($type, 'int')) {
            return gmp_strval(gmp_init($data ?: '0', 16), 10);
        }

        if ($type === 'bool') {
            return $data !== '' && $data !== '0';
        }

        return $data;
    }

    private function addressToHex(string $address): string
    {
        if (str_starts_with($address, '0x') || str_starts_with($address, '41')) {
            return ltrim($address, '0x');
        }
        return bin2hex(Base58::decodeCheck($address));
    }

    private function hexToBase58(string $hex): string
    {
        return Base58::encodeCheck(hex2bin($hex));
    }

    private function getAddressFromSigner(Secp256k1Signer $signer): string
    {
        $publicKey = $signer->getPublicKey();
        $publicKeyWithoutPrefix = substr($publicKey, 2);
        $hash = \Modules\Web3Wallet\Services\Chains\Core\Crypto\Keccak::hash256(hex2bin($publicKeyWithoutPrefix));
        $addressHex = '41' . substr($hash, -40);
        return Base58::encodeCheck(hex2bin($addressHex));
    }
}
