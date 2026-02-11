<?php

namespace Modules\Web3Wallet\Services\Chains\Solana;

use Modules\Web3Wallet\Services\Chains\Core\Crypto\Ed25519Signer;
use Modules\Web3Wallet\Services\Chains\Core\Encoding\Base58;

class SolanaTransaction
{
    private string $recentBlockhash;
    private array $instructions = [];
    private array $signers = [];

    public function __construct(string $recentBlockhash)
    {
        $this->recentBlockhash = $recentBlockhash;
    }

    /**
     * 添加指令
     */
    public function addInstruction(array $instruction): self
    {
        $this->instructions[] = $instruction;
        return $this;
    }

    /**
     * 签名并序列化交易
     */
    public function sign(Ed25519Signer $signer): string
    {
        $message = $this->compileMessage($signer->getAddress());
        $signature = $signer->sign($message);

        return $this->serialize($message, hex2bin($signature));
    }

    /**
     * 编译消息
     */
    private function compileMessage(string $feePayer): string
    {
        // 收集所有账户
        $accounts = $this->collectAccounts($feePayer);

        // 消息头
        $header = $this->compileHeader($accounts);

        // 账户地址
        $accountAddresses = $this->compileAccountAddresses($accounts);

        // 最近区块哈希
        $blockhash = Base58::decode($this->recentBlockhash);

        // 指令
        $instructions = $this->compileInstructions($accounts);

        return $header . $accountAddresses . $blockhash . $instructions;
    }

    /**
     * 收集所有账户
     */
    private function collectAccounts(string $feePayer): array
    {
        $accounts = [];
        $accountMap = [];

        // Fee payer 总是第一个
        $accounts[] = [
            'pubkey' => $feePayer,
            'isSigner' => true,
            'isWritable' => true,
        ];
        $accountMap[$feePayer] = 0;

        foreach ($this->instructions as $ix) {
            // 添加程序 ID
            if (!isset($accountMap[$ix['programId']])) {
                $accountMap[$ix['programId']] = count($accounts);
                $accounts[] = [
                    'pubkey' => $ix['programId'],
                    'isSigner' => false,
                    'isWritable' => false,
                ];
            }

            // 添加账户
            foreach ($ix['keys'] as $key) {
                if (!isset($accountMap[$key['pubkey']])) {
                    $accountMap[$key['pubkey']] = count($accounts);
                    $accounts[] = $key;
                } else {
                    // 合并权限
                    $idx = $accountMap[$key['pubkey']];
                    $accounts[$idx]['isSigner'] = $accounts[$idx]['isSigner'] || $key['isSigner'];
                    $accounts[$idx]['isWritable'] = $accounts[$idx]['isWritable'] || $key['isWritable'];
                }
            }
        }

        // 排序：签名者在前，可写在前
        usort($accounts, function ($a, $b) {
            if ($a['isSigner'] !== $b['isSigner']) {
                return $b['isSigner'] <=> $a['isSigner'];
            }
            return $b['isWritable'] <=> $a['isWritable'];
        });

        return $accounts;
    }

    /**
     * 编译消息头
     */
    private function compileHeader(array $accounts): string
    {
        $numRequiredSignatures = 0;
        $numReadonlySignedAccounts = 0;
        $numReadonlyUnsignedAccounts = 0;

        foreach ($accounts as $account) {
            if ($account['isSigner']) {
                $numRequiredSignatures++;
                if (!$account['isWritable']) {
                    $numReadonlySignedAccounts++;
                }
            } else {
                if (!$account['isWritable']) {
                    $numReadonlyUnsignedAccounts++;
                }
            }
        }

        return chr($numRequiredSignatures) .
               chr($numReadonlySignedAccounts) .
               chr($numReadonlyUnsignedAccounts);
    }

    /**
     * 编译账户地址
     */
    private function compileAccountAddresses(array $accounts): string
    {
        $data = $this->encodeLength(count($accounts));

        foreach ($accounts as $account) {
            $data .= Base58::decode($account['pubkey']);
        }

        return $data;
    }

    /**
     * 编译指令
     */
    private function compileInstructions(array $accounts): string
    {
        $accountMap = [];
        foreach ($accounts as $i => $account) {
            $accountMap[$account['pubkey']] = $i;
        }

        $data = $this->encodeLength(count($this->instructions));

        foreach ($this->instructions as $ix) {
            // 程序 ID 索引
            $data .= chr($accountMap[$ix['programId']]);

            // 账户索引
            $data .= $this->encodeLength(count($ix['keys']));
            foreach ($ix['keys'] as $key) {
                $data .= chr($accountMap[$key['pubkey']]);
            }

            // 数据
            $ixData = $ix['data'] ?? '';
            $data .= $this->encodeLength(strlen($ixData));
            $data .= $ixData;
        }

        return $data;
    }

    /**
     * 序列化交易
     */
    private function serialize(string $message, string $signature): string
    {
        // 签名数量
        $data = $this->encodeLength(1);
        // 签名
        $data .= $signature;
        // 消息
        $data .= $message;

        return base64_encode($data);
    }

    /**
     * 编码变长整数
     */
    private function encodeLength(int $length): string
    {
        $bytes = '';
        while (true) {
            $byte = $length & 0x7f;
            $length >>= 7;
            if ($length === 0) {
                $bytes .= chr($byte);
                break;
            }
            $bytes .= chr($byte | 0x80);
        }
        return $bytes;
    }
}
