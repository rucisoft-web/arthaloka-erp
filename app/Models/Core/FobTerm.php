<?php

namespace App\Models\Core;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabel `fob_terms`.
 */
class FobTerm extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];
}
