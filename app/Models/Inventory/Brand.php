<?php

namespace App\Models\Inventory;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabel `brands`.
 */
class Brand extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];
}
