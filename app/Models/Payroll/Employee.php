<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Core\Branch;
use App\Models\Core\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `employees`.
 */
class Employee extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'nik' => 'encrypted',
            'npwp' => 'encrypted',
            'join_date' => 'date',
            'resign_date' => 'date',
            'is_salesperson' => 'boolean',
            'is_pph21_subject' => 'boolean',
            'uses_ptkp' => 'boolean',
            'prior_income' => 'decimal:4',
            'prior_pph21' => 'decimal:4',
            'bank_account_number' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function salaryComponents(): HasMany
    {
        return $this->hasMany(EmployeeSalaryComponent::class, 'employee_id');
    }
}
