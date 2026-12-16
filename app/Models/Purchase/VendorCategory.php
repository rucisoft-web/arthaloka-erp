<?php

namespace App\Models\Purchase;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabel `vendor_categories`.
 */
class VendorCategory extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];
}
