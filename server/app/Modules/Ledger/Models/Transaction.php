<?php

namespace App\Modules\Ledger\Models;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transaction extends BaseModel
{
    use SoftDeletes;

    public const TYPE_EXPENSE = 'expense';
    public const TYPE_INCOME = 'income';
    public const TYPE_TRANSFER = 'transfer';
    public const TYPE_REFUND = 'refund';
    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPES = [
        self::TYPE_EXPENSE,
        self::TYPE_INCOME,
        self::TYPE_TRANSFER,
        self::TYPE_REFUND,
        self::TYPE_ADJUSTMENT,
    ];

    /** 允许通过记账接口创建/修改的类型（adjustment 仅由对账接口生成） */
    public const USER_TYPES = [
        self::TYPE_EXPENSE,
        self::TYPE_INCOME,
        self::TYPE_TRANSFER,
        self::TYPE_REFUND,
    ];

    protected $table = 'transactions';

    protected $fillable = [
        'family_id',
        'account_id',
        'to_account_id',
        'category_id',
        'member_id',
        'type',
        'amount_cents',
        'occurred_at',
        'note',
        'related_transaction_id',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'family_id' => 'integer',
            'account_id' => 'integer',
            'to_account_id' => 'integer',
            'category_id' => 'integer',
            'member_id' => 'integer',
            'amount_cents' => 'integer',
            'occurred_at' => 'datetime',
            'related_transaction_id' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function related(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_transaction_id');
    }

    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'transaction_attachment', 'transaction_id', 'file_id');
    }
}
