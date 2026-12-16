<?php

namespace App\Models\CashBank;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Ledger\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `bank_transfer_charges`.
 */
class BankTransferCharge extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function bankTransfer(): BelongsTo
    {
        return $this->belongsTo(BankTransfer::class, 'bank_transfer_id');
    }
}
