<?php

namespace App\Models\Tax;

use Illuminate\Database\Eloquent\Model;

/**
 * Tabel `tax_transaction_codes`.
 */
class TaxTransactionCode extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'uses_dpp_other' => 'boolean',
        ];
    }
}
