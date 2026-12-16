<?php

namespace App\Models\Inventory;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `item_warehouse_balances`.
 */
class ItemWarehouseBalance extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'qty_on_hand' => 'decimal:6',
            'qty_ordered' => 'decimal:6',
            'qty_on_order' => 'decimal:6',
            'qty_in_transit' => 'decimal:6',
            'value' => 'decimal:4',
            'avg_cost' => 'decimal:4',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}
