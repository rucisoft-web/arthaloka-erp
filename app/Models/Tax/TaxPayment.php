<?php

namespace App\Models\Tax;

use App\Models\CashBank\CashPayment;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `tax_payments`.
 */
class TaxPayment extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'paid_date' => 'date',
            'amount' => 'decimal:4',
        ];
    }

    public function cashPayment(): BelongsTo
    {
        return $this->belongsTo(CashPayment::class, 'cash_payment_id');
    }
}
