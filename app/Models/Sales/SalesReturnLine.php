<?php

namespace App\Models\Sales;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Core\Department;
use App\Models\Core\Project;
use App\Models\Inventory\Item;
use App\Models\Inventory\Unit;
use App\Models\Inventory\Warehouse;
use App\Models\Tax\TaxCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `sales_return_lines`.
 */
class SalesReturnLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:6',
            'unit_ratio' => 'decimal:6',
            'qty_base' => 'decimal:6',
            'unit_price' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'dpp_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'line_total' => 'decimal:4',
            'restock' => 'boolean',
            'unit_cost' => 'decimal:4',
            'cost_amount' => 'decimal:4',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function salesDeliveryLine(): BelongsTo
    {
        return $this->belongsTo(SalesDeliveryLine::class, 'sales_delivery_line_id');
    }

    public function salesInvoiceLine(): BelongsTo
    {
        return $this->belongsTo(SalesInvoiceLine::class, 'sales_invoice_line_id');
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class, 'sales_return_id');
    }

    public function tax2Code(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'tax2_code_id');
    }

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'tax_code_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}
