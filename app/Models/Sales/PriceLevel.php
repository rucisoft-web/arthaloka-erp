<?php

namespace App\Models\Sales;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `price_levels`.
 */
class PriceLevel extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function itemPrices(): HasMany
    {
        return $this->hasMany(ItemPrice::class, 'price_level_id');
    }
}
