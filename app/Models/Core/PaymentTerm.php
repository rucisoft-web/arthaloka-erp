<?php

namespace App\Models\Core;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabel `payment_terms`.
 */
class PaymentTerm extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'discount_percent' => 'decimal:4',
            'is_cod' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
