<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Abi;

use Modules\Web3Wallet\Services\Chains\Core\Crypto\Keccak;

class EventParser
{
    private array $events = [];

    public function __construct(array $abi)
    {
        foreach ($abi as $item) {
            if (($item['type'] ?? '') === 'event') {
                $signature = $this->getEventSignature($item);
                $topic = '0x' . Keccak::hash256($signature);
                $this->events[$topic] = $item;
            }
        }
    }

    /**
     * 解析日志
     */
    public function parseLog(array $log): ?array
    {
        $topics = $log['topics'] ?? [];
        if (empty($topics)) {
            return null;
        }

        $topic0 = $topics[0];
        if (!isset($this->events[$topic0])) {
            return null;
        }

        $event = $this->events[$topic0];
        $indexed = [];
        $nonIndexed = [];

        foreach ($event['inputs'] as $input) {
            if ($input['indexed'] ?? false) {
                $indexed[] = $input;
            } else {
                $nonIndexed[] = $input;
            }
        }

        $result = [
            'name' => $event['name'],
            'args' => [],
        ];

        // 解析 indexed 参数（从 topics）
        $topicIndex = 1;
        foreach ($indexed as $input) {
            if (isset($topics[$topicIndex])) {
                $result['args'][$input['name']] = $this->decodeIndexedParam(
                    $input['type'],
                    $topics[$topicIndex]
                );
            }
            $topicIndex++;
        }

        // 解析 non-indexed 参数（从 data）
        if (!empty($nonIndexed) && isset($log['data']) && $log['data'] !== '0x') {
            $types = array_column($nonIndexed, 'type');
            $names = array_column($nonIndexed, 'name');
            $values = AbiDecoder::decodeParameters($types, $log['data']);

            foreach ($names as $i => $name) {
                $result['args'][$name] = $values[$i];
            }
        }

        return $result;
    }

    /**
     * 解码 indexed 参数
     */
    private function decodeIndexedParam(string $type, string $topic): mixed
    {
        $topic = ltrim($topic, '0x');

        if ($type === 'address') {
            return '0x' . substr($topic, 24);
        }

        if (preg_match('/^uint(\d*)$/', $type) || preg_match('/^int(\d*)$/', $type)) {
            return gmp_strval(gmp_init($topic, 16), 10);
        }

        if ($type === 'bool') {
            return $topic !== str_repeat('0', 64);
        }

        // bytes32 等固定长度
        if (preg_match('/^bytes(\d+)$/', $type)) {
            return '0x' . $topic;
        }

        // 动态类型的 indexed 参数是 keccak256 哈希
        return '0x' . $topic;
    }

    /**
     * 获取事件签名
     */
    private function getEventSignature(array $event): string
    {
        $types = array_column($event['inputs'], 'type');
        return $event['name'] . '(' . implode(',', $types) . ')';
    }

    /**
     * 获取事件 topic
     */
    public function getEventTopic(string $eventName): ?string
    {
        foreach ($this->events as $topic => $event) {
            if ($event['name'] === $eventName) {
                return $topic;
            }
        }
        return null;
    }

    /**
     * 获取所有事件
     */
    public function getEvents(): array
    {
        return $this->events;
    }
}
