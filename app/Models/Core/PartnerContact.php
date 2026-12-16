<?php

namespace App\Models\Core;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabel `partner_contacts`.
 */
class PartnerContact extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];
}
