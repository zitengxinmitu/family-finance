<?php

namespace App\Modules\Ledger\Models;

use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionAttachment extends BaseModel
{
    protected $table = 'transaction_attachment';

    public $timestamps = false;

    protected $fillable = [
        'transaction_id',
        'file_id',
    ];

    protected function casts(): array
    {
        return [
            'transaction_id' => 'integer',
            'file_id' => 'integer',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}
