<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Abi;

use Modules\Web3Wallet\Services\Chains\DataObjects\DecodedInput;

class TransactionDecoder
{
    private array $functions = [];

    public function __construct(array $abi)
    {
        foreach ($abi as $item) {
            if (($item['type'] ?? '') === 'function') {
                $selector = AbiEncoder::getFunctionSelector(
                    $item['name'],
                    array_column($item['inputs'] ?? [], 'type')
                );
                $this->functions[$selector] = $item;
            }
        }
    }

    /**
     * 解码交易 input
     */
    public function decodeInput(string $data): ?DecodedInput
    {
        $data = ltrim($data, '0x');
        
        if (strlen($data) < 8) {
            return null;
        }

        $selector = substr($data, 0, 8);
        
        if (!isset($this->functions[$selector])) {
            return null;
        }

        $function = $this->functions[$selector];
        $paramsData = substr($data, 8);

        $types = array_column($function['inputs'] ?? [], 'type');
        $names = array_column($function['inputs'] ?? [], 'name');

        if (empty($types)) {
            return new DecodedInput($function['name'], [], $selector);
        }

        $values = AbiDecoder::decodeParameters($types, $paramsData);
        $params = [];

        foreach ($names as $i => $name) {
            $params[$name ?: "param{$i}"] = $values[$i] ?? null;
        }

        return new DecodedInput($function['name'], $params, $selector);
    }

    /**
     * 根据选择器获取函数
     */
    public function getFunctionBySelector(string $selector): ?array
    {
        $selector = ltrim($selector, '0x');
        return $this->functions[$selector] ?? null;
    }

    /**
     * 获取所有函数
     */
    public function getFunctions(): array
    {
        return $this->functions;
    }
}
