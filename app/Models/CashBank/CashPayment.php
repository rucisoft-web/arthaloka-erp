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
use App\Services\Posting\Contracts\Postable;
use App\Services\Posting\JournalDraft;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `cash_payments`.
 */
class CashPayment extends Model implements Postable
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
            'cheque_date' => 'date',
            'is_petty_cash_replenishment' => 'boolean',
            'amount' => 'decimal:4',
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

    public function lines(): HasMany
    {
        return $this->hasMany(CashPaymentLine::class, 'cash_payment_id')->orderBy('line_no');
    }

    /** Pembayaran: debit akun lawan per baris, kredit akun kas/bank (FR-CB-02). */
    public function buildJournal(JournalDraft $draft): void
    {
        $total = '0';
        foreach ($this->lines as $line) {
            $draft->debit($line->account_id, (string) $line->amount, array_filter([
                'department_id' => $line->department_id,
                'project_id' => $line->project_id,
                'partner_type' => $line->partner_type,
                'partner_id' => $line->partner_id,
                'memo' => $line->memo ?? $line->petty_voucher_number,
                'source_line_type' => 'cash_payment_line',
                'source_line_id' => $line->id,
            ]));
            $total = bcadd($total, (string) $line->amount, 4);
        }
        $draft->credit($this->bankAccount->account_id, $total, ['memo' => $this->payee_name]);
    }

    public function journalDescription(): ?string
    {
        return $this->notes ?? ('Pembayaran '.$this->payee_name);
    }
}
