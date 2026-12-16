<?php

namespace App\Models\Purchase;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Ledger\Account;
use App\Models\Ledger\ExpenseEntry;
use App\Models\Tax\TaxCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `purchase_payment_allocations`.
 */
class PurchasePaymentAllocation extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'pph_base_amount' => 'decimal:4',
            'pph_amount' => 'decimal:4',
            'fx_gain_loss' => 'decimal:4',
        ];
    }

    public function discountAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'discount_account_id');
    }

    public function expenseEntry(): BelongsTo
    {
        return $this->belongsTo(ExpenseEntry::class, 'expense_entry_id');
    }

    public function pphTaxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'pph_tax_code_id');
    }

    public function purchaseDownPayment(): BelongsTo
    {
        return $this->belongsTo(PurchaseDownPayment::class, 'purchase_down_payment_id');
    }

    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function purchasePayment(): BelongsTo
    {
        return $this->belongsTo(PurchasePayment::class, 'purchase_payment_id');
    }
}
