<?php

namespace App\Models\Core;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Sales\ItemPrice;
use App\Models\System\ApprovalRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `branches`.
 */
class Branch extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_head_office' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function numberFormats(): HasMany
    {
        return $this->hasMany(NumberFormat::class, 'branch_id');
    }

    public function itemPrices(): HasMany
    {
        return $this->hasMany(ItemPrice::class, 'branch_id');
    }

    public function approvalRules(): HasMany
    {
        return $this->hasMany(ApprovalRule::class, 'branch_id');
    }
}
