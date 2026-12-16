<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Core\Department;
use App\Models\Core\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `salary_record_employees`.
 */
class SalaryRecordEmployee extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'earnings' => 'decimal:4',
            'deductions' => 'decimal:4',
            'pph21_rate' => 'decimal:6',
            'pph21_amount' => 'decimal:4',
            'net_pay' => 'decimal:4',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function salaryRecord(): BelongsTo
    {
        return $this->belongsTo(SalaryRecord::class, 'salary_record_id');
    }

    public function salaryRecordLines(): HasMany
    {
        return $this->hasMany(SalaryRecordLine::class, 'salary_record_employee_id');
    }
}
