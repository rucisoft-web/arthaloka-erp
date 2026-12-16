<?php

namespace App\Models\CashBank;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Core\Department;
use App\Models\Core\Project;
use App\Models\Ledger\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `cash_payment_lines`.
 */
class CashPaymentLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function cashPayment(): BelongsTo
    {
        return $this->belongsTo(CashPayment::class, 'cash_payment_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}
