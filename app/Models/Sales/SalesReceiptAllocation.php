<?php

namespace App\Models\Sales;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Ledger\Account;
use App\Models\Tax\TaxCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `sales_receipt_allocations`.
 */
class SalesReceiptAllocation extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'pph_amount' => 'decimal:4',
            'fx_gain_loss' => 'decimal:4',
        ];
    }

    public function discountAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'discount_account_id');
    }

    public function pphTaxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'pph_tax_code_id');
    }

    public function salesDownPayment(): BelongsTo
    {
        return $this->belongsTo(SalesDownPayment::class, 'sales_down_payment_id');
    }

    public function salesInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    public function salesReceipt(): BelongsTo
    {
        return $this->belongsTo(SalesReceipt::class, 'sales_receipt_id');
    }
}
