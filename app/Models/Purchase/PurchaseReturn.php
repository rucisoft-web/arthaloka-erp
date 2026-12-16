<?php

namespace App\Models\Purchase;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\IsDocument;
use App\Models\Core\Branch;
use App\Models\Core\Currency;
use App\Models\Core\Department;
use App\Models\Core\NumberFormat;
use App\Models\Core\Project;
use App\Models\Ledger\JournalEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `purchase_returns`.
 */
class PurchaseReturn extends Model
{
    use BelongsToCompany, IsDocument;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'exchange_rate' => 'decimal:6',
            'custom_attributes' => 'array',
            'posted_at' => 'datetime',
            'approved_at' => 'datetime',
            'voided_at' => 'datetime',
            'tax_inclusive' => 'boolean',
            'subtotal' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'dpp_amount' => 'decimal:4',
            'dpp_other_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'luxury_tax_amount' => 'decimal:4',
            'charges_amount' => 'decimal:4',
            'total' => 'decimal:4',
            'printed_at' => 'datetime',
            'emailed_at' => 'datetime',
            'tax_invoice_date' => 'date',
        ];
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function numberFormat(): BelongsTo
    {
        return $this->belongsTo(NumberFormat::class, 'number_format_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function purchaseDownPayment(): BelongsTo
    {
        return $this->belongsTo(PurchaseDownPayment::class, 'purchase_down_payment_id');
    }

    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function voidedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class, 'purchase_return_id')->orderBy('line_no');
    }
}
