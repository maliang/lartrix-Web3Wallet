<?php

namespace Modules\Web3Wallet\Services\Chains\Evm;

use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Services\Chains\Contracts\ChainAdapterInterface;
use Modules\Web3Wallet\Services\Chains\Contracts\ContractInterface;
use Modules\Web3Wallet\Services\Chains\Core\Abi\AbiEncoder;
use Modules\Web3Wallet\Services\Chains\Core\Bip\HdWallet;
use Modules\Web3Wallet\Services\Chains\Core\Bip\Mnemonic;
use Modules\Web3Wallet\Services\Chains\Core\Crypto\Keccak;
use Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer;
use Modules\Web3Wallet\Services\Chains\Core\RpcClient;
use Modules\Web3Wallet\Services\Chains\DataObjects\FeeEstimate;
use Modules\Web3Wallet\Services\Chains\DataObjects\TokenTransferRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionData;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionStatus;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransactionStatusEnum;
use Modules\Web3Wallet\Services\Chains\DataObjects\TransferRequest;
use Modules\Web3Wallet\Services\Chains\DataObjects\WalletData;

class EvmAdapter implements ChainAdapterInterface
{
    protected Chain $chain;
    protected RpcClient $rpc;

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

        return new WalletData(
            address: $signer->getAddress(),
            privateKey: $signer->getPrivateKey(),
            publicKey: $signer->getPublicKey(),
        );
    }

    public function importFromMnemonic(string $mnemonic, ?string $derivationPath = null): WalletData
    {
        $path = $derivationPath ?? HdWallet::PATH_ETH;
        $wallet = HdWallet::fromMnemonic($mnemonic)->derive($path);

        return new WalletData(
            address: $wallet->getAddress(),
            privateKey: $wallet->getPrivateKey(),
            publicKey: $wallet->getPublicKey(),
            mnemonic: $mnemonic,
            derivationPath: $path,
        );
    }

    public function isValidAddress(string $address): bool
    {
        if (!preg_match('/^0x[a-fA-F0-9]{40}$/', $address)) {
            return false;
        }

        // 检查 EIP-55 校验和（如果地址包含大写字母）
        if (preg_match('/[A-F]/', $address)) {
            return $this->isValidChecksumAddress($address);
        }

        return true;
    }

    private function isValidChecksumAddress(string $address): bool
    {
        $address = substr($address, 2);
        $hash = Keccak::hash256(strtolower($address));

        for ($i = 0; $i < 40; $i++) {
            $char = $address[$i];
            $hashChar = hexdec($hash[$i]);

            if (ctype_alpha($char)) {
                if ($hashChar >= 8 && $char !== strtoupper($char)) {
                    return false;
                }
                if ($hashChar < 8 && $char !== strtolower($char)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function getBalance(string $address): string
    {
        $result = $this->rpc->call('eth_getBalance', [$address, 'latest']);
        return $this->hexToDec($result);
    }

    public function getTokenBalance(string $address, string $contractAddress, int $decimals = 18): string
    {
        $data = '0x' . AbiEncoder::encodeFunctionCall('balanceOf', ['address'], [$address]);

        $result = $this->rpc->call('eth_call', [
            [
                'to' => $contractAddress,
                'data' => $data,
            ],
            'latest',
        ]);

        return $this->hexToDec($result);
    }

    public function transfer(TransferRequest $request): string
    {
        $signer = new Secp256k1Signer($request->privateKey);
        $from = $signer->getAddress();

        $nonce = $request->nonce ?? $this->getNonce($from);
        $gasPrice = $request->gasPrice ?? $this->getGasPrice();
        $gasLimit = $request->gasLimit ?? '21000';

        $tx = (new EvmTransaction($this->chain->chain_id))
            ->setNonce($nonce)
            ->setGasPrice($gasPrice)
            ->setGasLimit($gasLimit)
            ->setTo($request->toAddress)
            ->setValue($request->amount);

        if ($request->maxFeePerGas !== null) {
            $tx->setMaxFeePerGas($request->maxFeePerGas)
               ->setMaxPriorityFeePerGas($request->maxPriorityFeePerGas ?? '1500000000');
        }

        $signedTx = $tx->sign($signer);

        return $this->rpc->call('eth_sendRawTransaction', [$signedTx]);
    }

    public function transferToken(TokenTransferRequest $request): string
    {
        $signer = new Secp256k1Signer($request->privateKey);
        $from = $signer->getAddress();

        $data = '0x' . AbiEncoder::encodeFunctionCall(
            'transfer',
            ['address', 'uint256'],
            [$request->toAddress, $request->amount]
        );

        $nonce = $request->nonce ?? $this->getNonce($from);
        $gasPrice = $request->gasPrice ?? $this->getGasPrice();
        $gasLimit = $request->gasLimit ?? $this->estimateGas($from, $request->contractAddress, '0', $data);

        $tx = (new EvmTransaction($this->chain->chain_id))
            ->setNonce($nonce)
            ->setGasPrice($gasPrice)
            ->setGasLimit($gasLimit)
            ->setTo($request->contractAddress)
            ->setValue('0')
            ->setData($data);

        if ($request->maxFeePerGas !== null) {
            $tx->setMaxFeePerGas($request->maxFeePerGas)
               ->setMaxPriorityFeePerGas($request->maxPriorityFeePerGas ?? '1500000000');
        }

        $signedTx = $tx->sign($signer);

        return $this->rpc->call('eth_sendRawTransaction', [$signedTx]);
    }

    public function getTransaction(string $txHash): ?TransactionData
    {
        $tx = $this->rpc->call('eth_getTransactionByHash', [$txHash]);

        if ($tx === null) {
            return null;
        }

        return new TransactionData(
            hash: $tx['hash'],
            from: $tx['from'],
            to: $tx['to'] ?? '',
            value: $this->hexToDec($tx['value']),
            blockNumber: $tx['blockNumber'] ? hexdec($tx['blockNumber']) : null,
            gasUsed: null,
            gasPrice: $this->hexToDec($tx['gasPrice'] ?? '0'),
            input: $tx['input'] ?? '',
            nonce: hexdec($tx['nonce']),
            raw: $tx,
        );
    }

    public function getTransactionStatus(string $txHash): TransactionStatus
    {
        $receipt = $this->rpc->call('eth_getTransactionReceipt', [$txHash]);

        if ($receipt === null) {
            return new TransactionStatus(
                status: TransactionStatusEnum::PENDING,
                confirmations: 0,
            );
        }

        $currentBlock = $this->getBlockNumber();
        $txBlock = hexdec($receipt['blockNumber']);
        $confirmations = $currentBlock - $txBlock;

        $success = hexdec($receipt['status']) === 1;

        $gasUsed = $this->hexToDec($receipt['gasUsed']);
        $gasPrice = $this->hexToDec($receipt['effectiveGasPrice'] ?? '0');
        $fee = bcmul($gasUsed, $gasPrice);

        return new TransactionStatus(
            status: $success ? TransactionStatusEnum::CONFIRMED : TransactionStatusEnum::FAILED,
            confirmations: $confirmations,
            blockNumber: $txBlock,
            fee: $fee,
        );
    }

    public function estimateFee(string $from, string $to, string $amount, ?string $contractAddress = null): FeeEstimate
    {
        $gasPrice = $this->getGasPrice();

        if ($contractAddress !== null) {
            $data = '0x' . AbiEncoder::encodeFunctionCall(
                'transfer',
                ['address', 'uint256'],
                [$to, $amount]
            );
            $gasLimit = $this->estimateGas($from, $contractAddress, '0', $data);
        } else {
            $gasLimit = '21000';
        }

        $fee = bcmul($gasPrice, $gasLimit);

        return new FeeEstimate(
            fee: $fee,
            feeFormatted: $this->formatAmount($fee, $this->chain->decimals),
            gasPrice: $gasPrice,
            gasLimit: $gasLimit,
        );
    }

    public function contract(string $address, array $abi): ContractInterface
    {
        return new EvmContract($this, $address, $abi);
    }

    public function getBlockNumber(): int
    {
        $result = $this->rpc->call('eth_blockNumber', []);
        return hexdec($result);
    }

    public function getChainId(): int
    {
        return $this->chain->chain_id;
    }

    public function getChain(): Chain
    {
        return $this->chain;
    }

    public function getNonce(string $address): int
    {
        $result = $this->rpc->call('eth_getTransactionCount', [$address, 'pending']);
        return hexdec($result);
    }

    public function getGasPrice(): string
    {
        $result = $this->rpc->call('eth_gasPrice', []);
        return $this->hexToDec($result);
    }

    public function estimateGas(string $from, string $to, string $value, string $data = ''): string
    {
        $params = [
            'from' => $from,
            'to' => $to,
        ];

        if ($value !== '0' && $value !== '') {
            $params['value'] = '0x' . dechex((int)$value);
        }

        if ($data !== '') {
            $params['data'] = $data;
        }

        $result = $this->rpc->call('eth_estimateGas', [$params]);
        $gas = $this->hexToDec($result);

        // 增加 20% 余量
        return bcmul($gas, '1.2', 0);
    }

    public function getRpc(): RpcClient
    {
        return $this->rpc;
    }

    protected function hexToDec(string $hex): string
    {
        if ($hex === '0x' || $hex === '0x0' || $hex === '') {
            return '0';
        }
        $hex = ltrim($hex, '0x');
        if ($hex === '') {
            return '0';
        }
        return gmp_strval(gmp_init($hex, 16), 10);
    }

    protected function formatAmount(string $amount, int $decimals): string
    {
        if ($decimals === 0) {
            return $amount;
        }
        $value = bcdiv($amount, bcpow('10', (string)$decimals, 0), $decimals);
        return rtrim(rtrim($value, '0'), '.');
    }
}
