<?php

namespace App\Models\Core;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `companies`.
 */
class Company extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'npwp' => 'encrypted',
            'is_pkp' => 'boolean',
            'pkp_date' => 'date',
            'start_date' => 'date',
            'lock_date' => 'date',
            'allow_negative_stock' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_currency', 'code');
    }
}
