<?php

namespace App\Models\Tax;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Core\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `withholding_slips`.
 */
class WithholdingSlip extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'counterparty_tax_id' => 'encrypted',
            'base_amount' => 'decimal:4',
            'rate' => 'decimal:6',
            'tax_amount' => 'decimal:4',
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

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'tax_code_id');
    }
}
