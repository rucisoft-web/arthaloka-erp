<?php

namespace App\Models\Purchase;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\IsDocument;
use App\Models\Concerns\PostsWithJournalRule;
use App\Models\Core\Branch;
use App\Models\Core\Currency;
use App\Models\Core\Department;
use App\Models\Core\NumberFormat;
use App\Models\Core\PaymentTerm;
use App\Models\Core\Project;
use App\Models\Ledger\JournalEntry;
use App\Models\Tax\TaxCode;
use App\Models\User;
use App\Services\Posting\Contracts\Postable;
use App\Services\Posting\Rules\PurchaseDownPaymentRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `purchase_down_payments`.
 */
class PurchaseDownPayment extends Model implements Postable
{
    use BelongsToCompany, IsDocument, PostsWithJournalRule;

    public const JOURNAL_RULE = PurchaseDownPaymentRule::class;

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
            'due_date' => 'date',
            'tax_inclusive' => 'boolean',
            'dpp_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'total' => 'decimal:4',
            'used_amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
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

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function numberFormat(): BelongsTo
    {
        return $this->belongsTo(NumberFormat::class, 'number_format_id');
    }

    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class, 'payment_term_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'tax_code_id');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function vendorBankAccount(): BelongsTo
    {
        return $this->belongsTo(VendorBankAccount::class, 'vendor_bank_account_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function voidedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
