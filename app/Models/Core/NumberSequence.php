<?php

namespace App\Models\Core;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `number_sequences`.
 */
class NumberSequence extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public function numberFormat(): BelongsTo
    {
        return $this->belongsTo(NumberFormat::class, 'number_format_id');
    }
}
