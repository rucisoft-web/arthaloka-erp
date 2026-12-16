<?php

namespace App\Models\Inventory;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabel `units`.
 */
class Unit extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];
}
