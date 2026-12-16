<?php

namespace App\Models\CashBank;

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
 * Tabel `bank_transfers`.
 */
class BankTransfer extends Model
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
            'amount' => 'decimal:4',
            'to_amount' => 'decimal:4',
            'to_exchange_rate' => 'decimal:6',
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

    public function fromBankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'from_bank_account_id');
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

    public function toBankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'to_bank_account_id');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function voidedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(BankTransferCharge::class, 'bank_transfer_id');
    }
}
