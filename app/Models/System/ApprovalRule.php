<?php

namespace App\Models\System;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Core\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `approval_rules`.
 */
class ApprovalRule extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'min_amount' => 'decimal:4',
            'conditions' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalRuleStep::class, 'approval_rule_id');
    }
}
