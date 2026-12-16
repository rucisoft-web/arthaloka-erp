<?php

namespace App\Models\Concerns;

use App\Models\Core\Company;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isolasi tenant (NFR-06): semua query difilter company_id aktif dan
 * company_id terisi otomatis saat membuat record.
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder) {
            $current = app(CurrentCompany::class);
            if ($current->has()) {
                $builder->where($builder->qualifyColumn('company_id'), $current->id());
            }
        });

        static::creating(function ($model) {
            $current = app(CurrentCompany::class);
            if (empty($model->company_id) && $current->has()) {
                $model->company_id = $current->id();
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
