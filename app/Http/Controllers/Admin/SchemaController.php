<?php

namespace Modules\Web3Wallet\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Lartrix\Schema\Page\CrudPage;
use Lartrix\Schema\Page\OptForm;
use Lartrix\Schema\Form\Input;
use Lartrix\Schema\Form\Select;
use Lartrix\Schema\Form\SwitchC;
use Lartrix\Schema\Table\Column;

class SchemaController extends Controller
{
    public function show(string $page): JsonResponse
    {
        $schema = match ($page) {
            'chain' => $this->chainSchema(),
            'wallet' => $this->walletSchema(),
            'token' => $this->tokenSchema(),
            'transaction' => $this->transactionSchema(),
            default => null,
        };

        if (!$schema) {
            return response()->json(['success' => false, 'message' => '页面不存在'], 404);
        }

        return response()->json(['success' => true, 'data' => $schema]);
    }

    protected function chainSchema(): array
    {
        return CrudPage::make('链管理')
            ->api('/api/admin/web3wallet/chains')
            ->columns([
                Column::make('id', 'ID')->width(80),
                Column::make('slug', '标识')->width(100),
                Column::make('name', '名称')->width(150),
                Column::make('type', '类型')->width(100)->tag([
                    'evm' => ['label' => 'EVM', 'type' => 'info'],
                    'tron' => ['label' => 'TRON', 'type' => 'warning'],
                    'solana' => ['label' => 'Solana', 'type' => 'success'],
                ]),
                Column::make('chain_id', '链ID')->width(100),
                Column::make('symbol', '符号')->width(80),
                Column::make('is_testnet', '测试网')->width(80)->tag([
                    true => ['label' => '是', 'type' => 'warning'],
                    false => ['label' => '否', 'type' => 'default'],
                ]),
                Column::make('is_active', '状态')->width(80)->tag([
                    true => ['label' => '启用', 'type' => 'success'],
                    false => ['label' => '禁用', 'type' => 'error'],
                ]),
                Column::make('sort', '排序')->width(80),
            ])
            ->createForm($this->chainForm())
            ->editForm($this->chainForm())
            ->toArray();
    }

    protected function chainForm(): OptForm
    {
        return OptForm::make()
            ->items([
                Input::make('slug', '标识')->required()->placeholder('如: ethereum, bsc'),
                Input::make('name', '名称')->required(),
                Select::make('type', '类型')->required()->options([
                    ['label' => 'EVM 兼容链', 'value' => 'evm'],
                    ['label' => 'TRON', 'value' => 'tron'],
                    ['label' => 'Solana', 'value' => 'solana'],
                ]),
                Input::make('chain_id', '链ID')->type('number')->required(),
                Input::make('symbol', '原生币符号')->required()->placeholder('如: ETH, BNB'),
                Input::make('decimals', '精度')->type('number')->default(18),
                Input::make('rpc_url', 'RPC 地址')->required(),
                Input::make('rpc_url_backup', '备用 RPC'),
                Input::make('explorer_url', '区块浏览器'),
                Input::make('explorer_api_url', '浏览器 API'),
                Input::make('explorer_api_key', 'API Key'),
                Input::make('icon', '图标'),
                SwitchC::make('is_testnet', '测试网')->default(false),
                SwitchC::make('is_active', '启用')->default(true),
                Input::make('sort', '排序')->type('number')->default(0),
            ]);
    }

    protected function walletSchema(): array
    {
        return CrudPage::make('钱包管理')
            ->api('/api/admin/web3wallet/wallets')
            ->columns([
                Column::make('id', 'ID')->width(80),
                Column::make('name', '名称')->width(120),
                Column::make('address', '地址')->width(200)->copyable(),
                Column::make('type', '类型')->width(100)->tag([
                    'platform' => ['label' => '平台', 'type' => 'info'],
                    'user' => ['label' => '用户', 'type' => 'success'],
                    'hot' => ['label' => '热钱包', 'type' => 'warning'],
                    'cold' => ['label' => '冷钱包', 'type' => 'default'],
                ]),
                Column::make('user_id', '用户ID')->width(100),
                Column::make('is_imported', '导入')->width(80)->tag([
                    true => ['label' => '是', 'type' => 'info'],
                    false => ['label' => '否', 'type' => 'default'],
                ]),
                Column::make('is_active', '状态')->width(80)->tag([
                    true => ['label' => '启用', 'type' => 'success'],
                    false => ['label' => '禁用', 'type' => 'error'],
                ]),
                Column::make('created_at', '创建时间')->width(180),
            ])
            ->createForm($this->walletForm())
            ->editForm($this->walletEditForm())
            ->rowActions([
                ['label' => '同步余额', 'action' => 'post', 'api' => '/api/admin/web3wallet/wallets/{id}/sync-balance'],
            ])
            ->toArray();
    }

    protected function walletForm(): OptForm
    {
        return OptForm::make()
            ->items([
                Select::make('chain_id', '创建链')->required()->api('/api/admin/web3wallet/chains?all=1', 'id', 'name'),
                Select::make('type', '类型')->required()->options([
                    ['label' => '平台钱包', 'value' => 'platform'],
                    ['label' => '用户钱包', 'value' => 'user'],
                    ['label' => '热钱包', 'value' => 'hot'],
                    ['label' => '冷钱包', 'value' => 'cold'],
                ]),
                Input::make('name', '名称'),
                Input::make('user_id', '用户ID')->type('number'),
                Select::make('import_type', '导入方式')->options([
                    ['label' => '自动生成', 'value' => ''],
                    ['label' => '私钥导入', 'value' => 'private_key'],
                    ['label' => '助记词导入', 'value' => 'mnemonic'],
                ]),
                Input::make('private_key', '私钥')->showWhen('import_type', 'private_key'),
                Input::make('mnemonic', '助记词')->showWhen('import_type', 'mnemonic'),
                Input::make('derivation_path', '派生路径')->showWhen('import_type', 'mnemonic')->placeholder("m/44'/60'/0'/0/0"),
            ]);
    }

    protected function walletEditForm(): OptForm
    {
        return OptForm::make()
            ->items([
                Input::make('name', '名称'),
                Select::make('type', '类型')->options([
                    ['label' => '平台钱包', 'value' => 'platform'],
                    ['label' => '用户钱包', 'value' => 'user'],
                    ['label' => '热钱包', 'value' => 'hot'],
                    ['label' => '冷钱包', 'value' => 'cold'],
                ]),
                SwitchC::make('is_active', '启用'),
            ]);
    }

    protected function tokenSchema(): array
    {
        return CrudPage::make('代币管理')
            ->api('/api/admin/web3wallet/tokens')
            ->columns([
                Column::make('id', 'ID')->width(80),
                Column::make('chain.name', '所属链')->width(120),
                Column::make('symbol', '符号')->width(100),
                Column::make('name', '名称')->width(150),
                Column::make('contract_address', '合约地址')->width(200)->copyable(),
                Column::make('decimals', '精度')->width(80),
                Column::make('price_usd', 'USD价格')->width(120),
                Column::make('is_native', '原生币')->width(80)->tag([
                    true => ['label' => '是', 'type' => 'info'],
                    false => ['label' => '否', 'type' => 'default'],
                ]),
                Column::make('is_active', '状态')->width(80)->tag([
                    true => ['label' => '启用', 'type' => 'success'],
                    false => ['label' => '禁用', 'type' => 'error'],
                ]),
            ])
            ->createForm($this->tokenForm())
            ->editForm($this->tokenForm())
            ->toArray();
    }

    protected function tokenForm(): OptForm
    {
        return OptForm::make()
            ->items([
                Select::make('chain_id', '所属链')->required()->api('/api/admin/web3wallet/chains?all=1', 'id', 'name'),
                Input::make('contract_address', '合约地址')->required(),
                Input::make('symbol', '符号')->required(),
                Input::make('name', '名称')->required(),
                Input::make('decimals', '精度')->type('number')->default(18),
                Input::make('icon', '图标'),
                Input::make('price_usd', 'USD价格')->type('number'),
                SwitchC::make('is_native', '原生币')->default(false),
                SwitchC::make('is_active', '启用')->default(true),
                Input::make('sort', '排序')->type('number')->default(0),
            ]);
    }

    protected function transactionSchema(): array
    {
        return CrudPage::make('交易记录')
            ->api('/api/admin/web3wallet/transactions')
            ->columns([
                Column::make('id', 'ID')->width(80),
                Column::make('chain.name', '链')->width(100),
                Column::make('type', '类型')->width(100)->tag([
                    'transfer' => ['label' => '转账', 'type' => 'info'],
                    'token_transfer' => ['label' => '代币转账', 'type' => 'success'],
                    'swap' => ['label' => '兑换', 'type' => 'warning'],
                    'contract_call' => ['label' => '合约调用', 'type' => 'default'],
                    'approve' => ['label' => '授权', 'type' => 'info'],
                ]),
                Column::make('status', '状态')->width(100)->tag([
                    'pending' => ['label' => '待处理', 'type' => 'warning'],
                    'submitted' => ['label' => '已提交', 'type' => 'info'],
                    'confirming' => ['label' => '确认中', 'type' => 'info'],
                    'confirmed' => ['label' => '已确认', 'type' => 'success'],
                    'failed' => ['label' => '失败', 'type' => 'error'],
                    'cancelled' => ['label' => '已取消', 'type' => 'default'],
                ]),
                Column::make('tx_hash', '交易哈希')->width(200)->copyable(),
                Column::make('from_address', '发送地址')->width(150)->copyable(),
                Column::make('to_address', '接收地址')->width(150)->copyable(),
                Column::make('formatted_amount', '金额')->width(120),
                Column::make('confirmations', '确认数')->width(80),
                Column::make('created_at', '创建时间')->width(180),
            ])
            ->disableCreate()
            ->disableEdit()
            ->disableDelete()
            ->rowActions([
                ['label' => '检查状态', 'action' => 'post', 'api' => '/api/admin/web3wallet/transactions/{id}/check-status'],
            ])
            ->toArray();
    }
}
