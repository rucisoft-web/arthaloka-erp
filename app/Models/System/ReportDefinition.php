<?php

namespace App\Models\System;

use Illuminate\Database\Eloquent\Model;

/**
 * Tabel `report_definitions`.
 */
class ReportDefinition extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'default_params' => 'array',
            'available_columns' => 'array',
        ];
    }
}
