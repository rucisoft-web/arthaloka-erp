<?php

namespace App\Models\Purchase;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `purchase_invoice_down_payments`.
 */
class PurchaseInvoiceDownPayment extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
        ];
    }

    public function purchaseDownPayment(): BelongsTo
    {
        return $this->belongsTo(PurchaseDownPayment::class, 'purchase_down_payment_id');
    }

    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }
}
