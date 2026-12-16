<?php

namespace App\Models\Purchase;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Core\Currency;
use App\Models\Core\PaymentTerm;
use App\Models\Ledger\Account;
use App\Models\Tax\TaxCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `vendors`.
 */
class Vendor extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_cod' => 'boolean',
            'default_discount_percent' => 'decimal:4',
            'tax_id_number' => 'encrypted',
            'is_pkp' => 'boolean',
            'custom_attributes' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VendorCategory::class, 'category_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function defaultPphTaxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'default_pph_tax_code_id');
    }

    public function downPaymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'down_payment_account_id');
    }

    public function payableAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payable_account_id');
    }

    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class, 'payment_term_id');
    }

    public function purchaseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'purchase_account_id');
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(VendorBankAccount::class, 'vendor_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(VendorPrice::class, 'vendor_id');
    }
}
