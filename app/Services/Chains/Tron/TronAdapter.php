<?php

namespace Modules\Web3Wallet\Services\Chains\Tron;

use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Services\Chains\Contracts\ChainAdapterInterface;
use Modules\Web3Wallet\Services\Chains\Contracts\ContractInterface;
use Modules\Web3Wallet\Services\Chains\Core\Bip\HdWallet;
use Modules\Web3Wallet\Services\Chains\Core\Bip\Mnemonic;
use Modules\Web3Wallet\Services\Chains\Core\Crypto\Keccak;
use Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer;
use Modules\Web3Wallet\Services\Chains\Core\Encoding\Base58;
use Modules\Web3Wallet\Services\Chains\Core\RpcClient;
use Modules\Web3Wallet\Services\Chains\DataObjects\FeeEstimate;
use Modules\Web3Wallet\Services\Chains\DataObjects\TokenTransferRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionData;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionStatus;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionStatusEnum;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransferRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\WalletData;

class TronAdapter implements ChainAdapterInterface
{
    protected Chain $chain;
    protected RpcClient $rpc;

    // TRON 地址前缀
    private const ADDRESS_PREFIX = 0x41;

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
        $signer = new Secp256k1Signer($privateKey);
        $address = $this->publicKeyToAddress($signer->getPublicKey());

        return new WalletData(
            address: $address,
            privateKey: $signer->getPrivateKey(),
            publicKey: $signer->getPublicKey(),
        );
    }

    public function importFromMnemonic(string $mnemonic, ?string $derivationPath = null): WalletData
    {
        $path = $derivationPath ?? HdWallet::PATH_TRON;
        $wallet = HdWallet::fromMnemonic($mnemonic)->derive($path);
        $address = $this->publicKeyToAddress($wallet->getPublicKey());

        return new WalletData(
            address: $address,
            privateKey: $wallet->getPrivateKey(),
            publicKey: $wallet->getPublicKey(),
            mnemonic: $mnemonic,
            derivationPath: $path,
        );
    }

    /**
     * 公钥转 TRON 地址
     */
    private function publicKeyToAddress(string $publicKey): string
    {
        // 移除 04 前缀
        $publicKeyWithoutPrefix = substr($publicKey, 2);
        // Keccak256 哈希
        $hash = Keccak::hash256(hex2bin($publicKeyWithoutPrefix));
        // 取后 20 字节
        $addressHex = substr($hash, -40);
        // 添加 TRON 前缀 0x41
        $addressWithPrefix = dechex(self::ADDRESS_PREFIX) . $addressHex;
        // Base58Check 编码
        return Base58::encodeCheck(hex2bin($addressWithPrefix));
    }

    /**
     * 地址转 Hex 格式
     */
    private function addressToHex(string $address): string
    {
        if (str_starts_with($address, '0x') || str_starts_with($address, '41')) {
            return ltrim($address, '0x');
        }
        // Base58 解码
        $decoded = Base58::decodeCheck($address);
        return bin2hex($decoded);
    }

    public function isValidAddress(string $address): bool
    {
        // Base58 格式 (T 开头)
        if (str_starts_with($address, 'T') && strlen($address) === 34) {
            try {
                $decoded = Base58::decodeCheck($address);
                return strlen($decoded) === 21 && ord($decoded[0]) === self::ADDRESS_PREFIX;
            } catch (\Exception $e) {
                return false;
            }
        }

        // Hex 格式 (41 开头)
        if (preg_match('/^(0x)?41[a-fA-F0-9]{40}$/', $address)) {
            return true;
        }

        return false;
    }

    public function getBalance(string $address): string
    {
        $hexAddress = $this->addressToHex($address);

        $result = $this->rpc->post('/wallet/getaccount', [
            'address' => $hexAddress,
            'visible' => false,
        ]);

        // 返回 SUN 单位 (1 TRX = 1,000,000 SUN)
        return (string)($result['balance'] ?? 0);
    }

    public function getTokenBalance(string $address, string $contractAddress, int $decimals = 6): string
    {
        $hexAddress = $this->addressToHex($address);
        $hexContract = $this->addressToHex($contractAddress);

        // 调用 TRC20 balanceOf
        $parameter = str_pad(substr($hexAddress, 2), 64, '0', STR_PAD_LEFT);

        $result = $this->rpc->post('/wallet/triggersmartcontract', [
            'owner_address' => $hexAddress,
            'contract_address' => $hexContract,
            'function_selector' => 'balanceOf(address)',
            'parameter' => $parameter,
            'visible' => false,
        ]);

        if (!isset($result['constant_result'][0])) {
            return '0';
        }

        $hex = $result['constant_result'][0];
        return gmp_strval(gmp_init($hex, 16), 10);
    }

    public function transfer(TransferRequest $request): string
    {
        $signer = new Secp256k1Signer($request->privateKey);
        $fromHex = $this->addressToHex($this->publicKeyToAddress($signer->getPublicKey()));
        $toHex = $this->addressToHex($request->toAddress);

        // 创建交易
        $tx = $this->rpc->post('/wallet/createtransaction', [
            'owner_address' => $fromHex,
            'to_address' => $toHex,
            'amount' => (int)$request->amount,
            'visible' => false,
        ]);

        if (!isset($tx['txID'])) {
            throw new \RuntimeException($tx['Error'] ?? 'Failed to create transaction');
        }

        // 签名
        $signedTx = $this->signTransaction($tx, $signer);

        // 广播
        $result = $this->rpc->post('/wallet/broadcasttransaction', $signedTx);

        if (!($result['result'] ?? false)) {
            throw new \RuntimeException($result['message'] ?? 'Broadcast failed');
        }

        return $tx['txID'];
    }

    public function transferToken(TokenTransferRequest $request): string
    {
        $signer = new Secp256k1Signer($request->privateKey);
        $fromHex = $this->addressToHex($this->publicKeyToAddress($signer->getPublicKey()));
        $toHex = $this->addressToHex($request->toAddress);
        $contractHex = $this->addressToHex($request->contractAddress);

        // TRC20 transfer 参数
        $toParam = str_pad(substr($toHex, 2), 64, '0', STR_PAD_LEFT);
        $amountParam = str_pad(gmp_strval(gmp_init($request->amount), 16), 64, '0', STR_PAD_LEFT);
        $parameter = $toParam . $amountParam;

        // 触发合约
        $tx = $this->rpc->post('/wallet/triggersmartcontract', [
            'owner_address' => $fromHex,
            'contract_address' => $contractHex,
            'function_selector' => 'transfer(address,uint256)',
            'parameter' => $parameter,
            'fee_limit' => 100000000, // 100 TRX
            'visible' => false,
        ]);

        if (!isset($tx['transaction']['txID'])) {
            throw new \RuntimeException($tx['result']['message'] ?? 'Failed to create transaction');
        }

        // 签名
        $signedTx = $this->signTransaction($tx['transaction'], $signer);

        // 广播
        $result = $this->rpc->post('/wallet/broadcasttransaction', $signedTx);

        if (!($result['result'] ?? false)) {
            throw new \RuntimeException($result['message'] ?? 'Broadcast failed');
        }

        return $tx['transaction']['txID'];
    }

    /**
     * 签名交易
     */
    private function signTransaction(array $tx, Secp256k1Signer $signer): array
    {
        $txID = $tx['txID'];
        $signature = $signer->signHash($txID);

        // 移除 0x 前缀
        $sig = ltrim($signature, '0x');

        $tx['signature'] = [$sig];
        return $tx;
    }

    public function getTransaction(string $txHash): ?TransactionData
    {
        $result = $this->rpc->post('/wallet/gettransactionbyid', [
            'value' => $txHash,
        ]);

        if (empty($result) || !isset($result['txID'])) {
            return null;
        }

        $contract = $result['raw_data']['contract'][0] ?? [];
        $value = $contract['parameter']['value'] ?? [];

        return new TransactionData(
            hash: $result['txID'],
            from: $this->hexToBase58($value['owner_address'] ?? ''),
            to: $this->hexToBase58($value['to_address'] ?? $value['contract_address'] ?? ''),
            value: (string)($value['amount'] ?? 0),
            blockNumber: null,
            gasUsed: null,
            gasPrice: null,
            input: null,
            nonce: null,
            raw: $result,
        );
    }

    /**
     * Hex 地址转 Base58
     */
    private function hexToBase58(string $hex): string
    {
        if (empty($hex)) {
            return '';
        }
        $hex = ltrim($hex, '0x');
        return Base58::encodeCheck(hex2bin($hex));
    }

    public function getTransactionStatus(string $txHash): TransactionStatus
    {
        $info = $this->rpc->post('/wallet/gettransactioninfobyid', [
            'value' => $txHash,
        ]);

        if (empty($info)) {
            return new TransactionStatus(
                status: TransactionStatusEnum::PENDING,
                confirmations: 0,
            );
        }

        $currentBlock = $this->getBlockNumber();
        $txBlock = $info['blockNumber'] ?? 0;
        $confirmations = $currentBlock - $txBlock;

        $receipt = $info['receipt'] ?? [];
        $success = ($receipt['result'] ?? 'SUCCESS') === 'SUCCESS';

        return new TransactionStatus(
            status: $success ? TransactionStatusEnum::CONFIRMED : TransactionStatusEnum::FAILED,
            confirmations: $confirmations,
            blockNumber: $txBlock,
            fee: (string)($info['fee'] ?? 0),
            extra: [
                'energy_used' => $receipt['energy_usage_total'] ?? 0,
                'bandwidth_used' => $info['net_usage'] ?? 0,
            ],
        );
    }

    public function estimateFee(string $from, string $to, string $amount, ?string $contractAddress = null): FeeEstimate
    {
        if ($contractAddress !== null) {
            // TRC20 转账估算
            $energyPrice = 420; // SUN per energy
            $estimatedEnergy = 65000;
            $fee = (string)($energyPrice * $estimatedEnergy);
        } else {
            // TRX 转账，消耗带宽
            $fee = '100000'; // 0.1 TRX 估算
        }

        return new FeeEstimate(
            fee: $fee,
            feeFormatted: bcdiv($fee, '1000000', 6),
            extra: [
                'energy_estimate' => $contractAddress ? 65000 : 0,
                'bandwidth_estimate' => $contractAddress ? 0 : 300,
            ],
        );
    }

    public function contract(string $address, array $abi): ContractInterface
    {
        return new TronContract($this, $address, $abi);
    }

    public function getBlockNumber(): int
    {
        $result = $this->rpc->post('/wallet/getnowblock', []);
        return $result['block_header']['raw_data']['number'] ?? 0;
    }

    public function getChainId(): int
    {
        return 0; // TRON 没有 chainId 概念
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
