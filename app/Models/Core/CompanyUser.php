<?php

namespace App\Models\Core;

use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `company_user`.
 */
class CompanyUser extends Model
{
    use BelongsToCompany;

    protected $table = 'company_user';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'own_transactions_only' => 'boolean',
            'hide_cost' => 'boolean',
            'access_schedule' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
