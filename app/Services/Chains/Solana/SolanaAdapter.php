<?php

namespace Modules\Web3Wallet\Services\Chains\Solana;

use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Services\Chains\Contracts\ChainAdapterInterface;
use Modules\Web3Wallet\Services\Chains\Contracts\ContractInterface;
use Modules\Web3Wallet\Services\Chains\Core\Bip\Mnemonic;
use Modules\Web3Wallet\Services\Chains\Core\Bip\SolanaHdWallet;
use Modules\Web3Wallet\Services\Chains\Core\Crypto\Ed25519Signer;
use Modules\Web3Wallet\Services\Chains\Core\Encoding\Base58;
use Modules\Web3Wallet\Services\Chains\Core\RpcClient;
use Modules\Web3Wallet\Services\Chains\DataObjects\FeeEstimate;
use Modules\Web3Wallet\Services\Chains\DataObjects\TokenTransferRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionData;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionStatus;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionStatusEnum;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransferRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\WalletData;

class SolanaAdapter implements ChainAdapterInterface
{
    protected Chain $chain;
    protected RpcClient $rpc;

    // Solana 常量
    private const LAMPORTS_PER_SOL = 1000000000;
    private const SYSTEM_PROGRAM_ID = '11111111111111111111111111111111';
    private const TOKEN_PROGRAM_ID = 'TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA';
    private const ASSOCIATED_TOKEN_PROGRAM_ID = 'ATokenGPvbdGVxr1b2hvZbsiqW5xWH25efTNsLJA8knL';

    public function __construct(Chain $chain)
    {
        $this->chain = $chain;
        $this->rpc = new RpcClient($chain->rpc_url);
    }

    public function generateWallet(): WalletData
    {
        $mnemonic = Mnemonic::generate(128);
        return $this->importFromMnemonic($mnemonic);
    }

    public function importFromPrivateKey(string $privateKey): WalletData
    {
        $signer = new Ed25519Signer($privateKey);

        return new WalletData(
            address: $signer->getAddress(),
            privateKey: $signer->getPrivateKey(),
            publicKey: $signer->getPublicKey(),
        );
    }

    public function importFromMnemonic(string $mnemonic, ?string $derivationPath = null): WalletData
    {
        $path = $derivationPath ?? SolanaHdWallet::PATH_DEFAULT;
        $signer = SolanaHdWallet::fromMnemonic($mnemonic)->derive($path);

        return new WalletData(
            address: $signer->getAddress(),
            privateKey: $signer->getPrivateKey(),
            publicKey: $signer->getPublicKey(),
            mnemonic: $mnemonic,
            derivationPath: $path,
        );
    }

    public function isValidAddress(string $address): bool
    {
        try {
            $decoded = Base58::decode($address);
            return strlen($decoded) === 32;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function getBalance(string $address): string
    {
        $result = $this->rpc->call('getBalance', [$address]);
        return (string)($result['value'] ?? 0);
    }

    public function getTokenBalance(string $address, string $contractAddress, int $decimals = 9): string
    {
        // 获取关联代币账户
        $ata = $this->getAssociatedTokenAddress($address, $contractAddress);

        try {
            $result = $this->rpc->call('getTokenAccountBalance', [$ata]);
            return $result['value']['amount'] ?? '0';
        } catch (\Exception $e) {
            return '0';
        }
    }

    /**
     * 获取关联代币账户地址
     */
    private function getAssociatedTokenAddress(string $owner, string $mint): string
    {
        $ownerBytes = Base58::decode($owner);
        $mintBytes = Base58::decode($mint);
        $programBytes = Base58::decode(self::TOKEN_PROGRAM_ID);
        $ataProgramBytes = Base58::decode(self::ASSOCIATED_TOKEN_PROGRAM_ID);

        // PDA 派生
        $seeds = [
            $ownerBytes,
            $programBytes,
            $mintBytes,
        ];

        return $this->findProgramAddress($seeds, $ataProgramBytes);
    }

    /**
     * 查找 PDA 地址
     */
    private function findProgramAddress(array $seeds, string $programId): string
    {
        for ($nonce = 255; $nonce >= 0; $nonce--) {
            try {
                $seedsWithNonce = array_merge($seeds, [chr($nonce)]);
                $buffer = implode('', $seedsWithNonce) . $programId . 'ProgramDerivedAddress';
                $hash = hash('sha256', $buffer, true);

                // 检查是否在曲线上
                if (!$this->isOnCurve($hash)) {
                    return Base58::encode($hash);
                }
            } catch (\Exception $e) {
                continue;
            }
        }

        throw new \RuntimeException('Unable to find PDA');
    }

    /**
     * 检查点是否在 Ed25519 曲线上
     */
    private function isOnCurve(string $point): bool
    {
        // 简化检查：尝试作为公钥使用
        try {
            sodium_crypto_sign_ed25519_pk_to_curve25519($point);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function transfer(TransferRequest $request): string
    {
        $signer = new Ed25519Signer($request->privateKey);
        $from = $signer->getAddress();

        // 获取最新区块哈希
        $blockhash = $this->getLatestBlockhash();

        // 构建交易
        $tx = new SolanaTransaction($blockhash);
        $tx->addInstruction(
            $this->createTransferInstruction($from, $request->toAddress, (int)$request->amount)
        );

        // 签名
        $signedTx = $tx->sign($signer);

        // 发送
        $result = $this->rpc->call('sendTransaction', [
            $signedTx,
            ['encoding' => 'base64', 'skipPreflight' => false],
        ]);

        return $result;
    }

    public function transferToken(TokenTransferRequest $request): string
    {
        $signer = new Ed25519Signer($request->privateKey);
        $from = $signer->getAddress();

        // 获取源和目标 ATA
        $sourceAta = $this->getAssociatedTokenAddress($from, $request->contractAddress);
        $destAta = $this->getAssociatedTokenAddress($request->toAddress, $request->contractAddress);

        // 获取最新区块哈希
        $blockhash = $this->getLatestBlockhash();

        // 构建交易
        $tx = new SolanaTransaction($blockhash);

        // 检查目标 ATA 是否存在，不存在则创建
        if (!$this->accountExists($destAta)) {
            $tx->addInstruction(
                $this->createAssociatedTokenAccountInstruction(
                    $from,
                    $destAta,
                    $request->toAddress,
                    $request->contractAddress
                )
            );
        }

        // 添加转账指令
        $tx->addInstruction(
            $this->createTokenTransferInstruction(
                $sourceAta,
                $destAta,
                $from,
                (int)$request->amount
            )
        );

        // 签名
        $signedTx = $tx->sign($signer);

        // 发送
        $result = $this->rpc->call('sendTransaction', [
            $signedTx,
            ['encoding' => 'base64', 'skipPreflight' => false],
        ]);

        return $result;
    }

    /**
     * 检查账户是否存在
     */
    private function accountExists(string $address): bool
    {
        try {
            $result = $this->rpc->call('getAccountInfo', [$address]);
            return $result['value'] !== null;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * 获取最新区块哈希
     */
    private function getLatestBlockhash(): string
    {
        $result = $this->rpc->call('getLatestBlockhash', []);
        return $result['value']['blockhash'];
    }

    /**
     * 创建 SOL 转账指令
     */
    private function createTransferInstruction(string $from, string $to, int $lamports): array
    {
        return [
            'programId' => self::SYSTEM_PROGRAM_ID,
            'keys' => [
                ['pubkey' => $from, 'isSigner' => true, 'isWritable' => true],
                ['pubkey' => $to, 'isSigner' => false, 'isWritable' => true],
            ],
            'data' => $this->encodeTransferData($lamports),
        ];
    }

    /**
     * 编码转账数据
     */
    private function encodeTransferData(int $lamports): string
    {
        // System Program Transfer 指令 (index = 2)
        $data = pack('V', 2); // 4 bytes, little-endian
        $data .= pack('P', $lamports); // 8 bytes, little-endian
        return $data;
    }

    /**
     * 创建 SPL Token 转账指令
     */
    private function createTokenTransferInstruction(string $source, string $dest, string $owner, int $amount): array
    {
        return [
            'programId' => self::TOKEN_PROGRAM_ID,
            'keys' => [
                ['pubkey' => $source, 'isSigner' => false, 'isWritable' => true],
                ['pubkey' => $dest, 'isSigner' => false, 'isWritable' => true],
                ['pubkey' => $owner, 'isSigner' => true, 'isWritable' => false],
            ],
            'data' => $this->encodeTokenTransferData($amount),
        ];
    }

    /**
     * 编码代币转账数据
     */
    private function encodeTokenTransferData(int $amount): string
    {
        // Token Program Transfer 指令 (index = 3)
        $data = chr(3);
        $data .= pack('P', $amount); // 8 bytes, little-endian
        return $data;
    }

    /**
     * 创建关联代币账户指令
     */
    private function createAssociatedTokenAccountInstruction(
        string $payer,
        string $ata,
        string $owner,
        string $mint
    ): array {
        return [
            'programId' => self::ASSOCIATED_TOKEN_PROGRAM_ID,
            'keys' => [
                ['pubkey' => $payer, 'isSigner' => true, 'isWritable' => true],
                ['pubkey' => $ata, 'isSigner' => false, 'isWritable' => true],
                ['pubkey' => $owner, 'isSigner' => false, 'isWritable' => false],
                ['pubkey' => $mint, 'isSigner' => false, 'isWritable' => false],
                ['pubkey' => self::SYSTEM_PROGRAM_ID, 'isSigner' => false, 'isWritable' => false],
                ['pubkey' => self::TOKEN_PROGRAM_ID, 'isSigner' => false, 'isWritable' => false],
            ],
            'data' => '',
        ];
    }

    public function getTransaction(string $txHash): ?TransactionData
    {
        $result = $this->rpc->call('getTransaction', [
            $txHash,
            ['encoding' => 'json', 'maxSupportedTransactionVersion' => 0],
        ]);

        if ($result === null) {
            return null;
        }

        $message = $result['transaction']['message'] ?? [];
        $accountKeys = $message['accountKeys'] ?? [];

        return new TransactionData(
            hash: $txHash,
            from: $accountKeys[0] ?? '',
            to: $accountKeys[1] ?? '',
            value: '0',
            blockNumber: $result['slot'] ?? null,
            timestamp: $result['blockTime'] ?? null,
            gasUsed: (string)($result['meta']['fee'] ?? 0),
            gasPrice: null,
            input: null,
            nonce: null,
            raw: $result,
        );
    }

    public function getTransactionStatus(string $txHash): TransactionStatus
    {
        $result = $this->rpc->call('getSignatureStatuses', [[$txHash]]);

        $status = $result['value'][0] ?? null;

        if ($status === null) {
            return new TransactionStatus(
                status: TransactionStatusEnum::PENDING,
                confirmations: 0,
            );
        }

        $confirmations = $status['confirmations'] ?? 0;
        $err = $status['err'] ?? null;

        if ($status['confirmationStatus'] === 'finalized') {
            return new TransactionStatus(
                status: $err === null ? TransactionStatusEnum::CONFIRMED : TransactionStatusEnum::FAILED,
                confirmations: $confirmations,
                error: $err ? json_encode($err) : null,
            );
        }

        return new TransactionStatus(
            status: TransactionStatusEnum::PENDING,
            confirmations: $confirmations,
        );
    }

    public function estimateFee(string $from, string $to, string $amount, ?string $contractAddress = null): FeeEstimate
    {
        // Solana 基础费用是 5000 lamports per signature
        $baseFee = 5000;

        if ($contractAddress !== null) {
            // SPL Token 转账可能需要创建 ATA
            $destAta = $this->getAssociatedTokenAddress($to, $contractAddress);
            if (!$this->accountExists($destAta)) {
                // 创建 ATA 需要租金
                $baseFee += 2039280; // ~0.002 SOL
            }
        }

        return new FeeEstimate(
            fee: (string)$baseFee,
            feeFormatted: bcdiv((string)$baseFee, (string)self::LAMPORTS_PER_SOL, 9),
        );
    }

    public function contract(string $address, array $abi): ContractInterface
    {
        return new SolanaProgram($this, $address);
    }

    public function getBlockNumber(): int
    {
        $result = $this->rpc->call('getSlot', []);
        return $result;
    }

    public function getChainId(): int
    {
        return 0; // Solana 没有 chainId 概念
    }

    public function getChain(): Chain
    {
        return $this->chain;
    }

    public function getRpc(): RpcClient
    {
        return $this->rpc;
    }
}
