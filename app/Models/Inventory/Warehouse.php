<?php

namespace App\Models\Inventory;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Core\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `warehouses`.
 */
class Warehouse extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_damaged_goods' => 'boolean',
            'is_consignment' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function itemWarehouseBalances(): HasMany
    {
        return $this->hasMany(ItemWarehouseBalance::class, 'warehouse_id');
    }

    public function costLayers(): HasMany
    {
        return $this->hasMany(CostLayer::class, 'warehouse_id');
    }

    public function itemBatches(): HasMany
    {
        return $this->hasMany(ItemBatch::class, 'warehouse_id');
    }
}
