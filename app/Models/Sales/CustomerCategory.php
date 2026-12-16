<?php

namespace App\Models\Sales;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `customer_categories`.
 */
class CustomerCategory extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(CustomerCategory::class, 'parent_id');
    }

    public function itemPrices(): HasMany
    {
        return $this->hasMany(ItemPrice::class, 'customer_category_id');
    }
}
