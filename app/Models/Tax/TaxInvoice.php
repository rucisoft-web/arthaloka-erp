<?php

namespace App\Models\Tax;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Core\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `tax_invoices`.
 */
class TaxInvoice extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tax_invoice_date' => 'date',
            'counterparty_tax_id' => 'encrypted',
            'dpp_amount' => 'decimal:4',
            'dpp_other_amount' => 'decimal:4',
            'ppn_amount' => 'decimal:4',
            'ppnbm_amount' => 'decimal:4',
            'is_creditable' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function coretaxExport(): BelongsTo
    {
        return $this->belongsTo(CoretaxExport::class, 'coretax_export_id');
    }

    public function replacesTaxInvoice(): BelongsTo
    {
        return $this->belongsTo(TaxInvoice::class, 'replaces_tax_invoice_id');
    }

    public function taxTransactionCodeRef(): BelongsTo
    {
        return $this->belongsTo(TaxTransactionCode::class, 'transaction_code', 'code');
    }
}
