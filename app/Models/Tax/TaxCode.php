<?php

namespace App\Models\Tax;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Ledger\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `tax_codes`.
 */
class TaxCode extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:6',
            'is_withholding' => 'boolean',
            'use_dpp_other' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function purchaseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'purchase_account_id');
    }

    public function salesAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'sales_account_id');
    }

    public function taxRates(): HasMany
    {
        return $this->hasMany(TaxRate::class, 'tax_code_id');
    }
}
