<?php

namespace Modules\Web3Wallet\Services\Chains\Core;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

class RpcClient
{
    private Client $client;
    private string $url;
    private int $requestId = 0;

    public function __construct(string $url, array $options = [])
    {
        $this->url = $url;
        $this->client = new Client(array_merge([
            'timeout' => 30,
            'connect_timeout' => 10,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
        ], $options));
    }

    /**
     * JSON-RPC 调用
     */
    public function call(string $method, array $params = []): mixed
    {
        $payload = [
            'jsonrpc' => '2.0',
            'method' => $method,
            'params' => $params,
            'id' => ++$this->requestId,
        ];

        try {
            $response = $this->client->post($this->url, [
                'json' => $payload,
            ]);

            $body = json_decode($response->getBody()->getContents(), true);

            if (isset($body['error'])) {
                throw new RuntimeException(
                    $body['error']['message'] ?? 'RPC Error',
                    $body['error']['code'] ?? -1
                );
            }

            return $body['result'] ?? null;
        } catch (GuzzleException $e) {
            throw new RuntimeException('RPC request failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * 批量 JSON-RPC 调用
     */
    public function batch(array $calls): array
    {
        $payload = [];
        foreach ($calls as $call) {
            $payload[] = [
                'jsonrpc' => '2.0',
                'method' => $call['method'],
                'params' => $call['params'] ?? [],
                'id' => ++$this->requestId,
            ];
        }

        try {
            $response = $this->client->post($this->url, [
                'json' => $payload,
            ]);

            $body = json_decode($response->getBody()->getContents(), true);
            $results = [];

            foreach ($body as $item) {
                if (isset($item['error'])) {
                    $results[] = ['error' => $item['error']];
                } else {
                    $results[] = ['result' => $item['result'] ?? null];
                }
            }

            return $results;
        } catch (GuzzleException $e) {
            throw new RuntimeException('RPC batch request failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * HTTP POST 请求
     */
    public function post(string $endpoint, array $data = []): array
    {
        try {
            $response = $this->client->post($this->url . $endpoint, [
                'json' => $data,
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (GuzzleException $e) {
            throw new RuntimeException('HTTP request failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * HTTP GET 请求
     */
    public function get(string $endpoint, array $query = []): array
    {
        try {
            $response = $this->client->get($this->url . $endpoint, [
                'query' => $query,
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (GuzzleException $e) {
            throw new RuntimeException('HTTP request failed: ' . $e->getMessage(), 0, $e);
        }
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(string $url): void
    {
        $this->url = $url;
    }
}
