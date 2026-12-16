<?php

namespace App\Models\Sales;

use App\Models\CashBank\BankAccount;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\IsDocument;
use App\Models\Concerns\PostsWithJournalRule;
use App\Models\Core\Branch;
use App\Models\Core\Currency;
use App\Models\Core\Department;
use App\Models\Core\NumberFormat;
use App\Models\Core\Project;
use App\Models\Ledger\JournalEntry;
use App\Models\User;
use App\Services\Posting\Contracts\Postable;
use App\Services\Posting\Rules\SalesReceiptRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `sales_receipts`.
 */
class SalesReceipt extends Model implements Postable
{
    use BelongsToCompany, IsDocument, PostsWithJournalRule;

    public const JOURNAL_RULE = SalesReceiptRule::class;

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
            'cheque_date' => 'date',
            'amount' => 'decimal:4',
            'bank_charge_amount' => 'decimal:4',
            'used_credit_amount' => 'decimal:4',
        ];
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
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

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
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

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function voidedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SalesReceiptAllocation::class, 'sales_receipt_id');
    }
}
