<?php

namespace App\Models\Inventory;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Ledger\Account;
use App\Models\Purchase\Vendor;
use App\Models\Purchase\VendorPrice;
use App\Models\Sales\ItemPrice;
use App\Models\Tax\TaxCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `items`.
 */
class Item extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'waste_percent' => 'decimal:4',
            'sales_price' => 'decimal:4',
            'min_sales_qty' => 'decimal:6',
            'purchase_price' => 'decimal:4',
            'min_purchase_qty' => 'decimal:6',
            'min_stock' => 'decimal:6',
            'max_stock' => 'decimal:6',
            'weight' => 'decimal:4',
            'custom_attributes' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function cogsAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cogs_account_id');
    }

    public function deliveredGoodsAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'delivered_goods_account_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }

    public function inventoryAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'inventory_account_id');
    }

    public function mainVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'main_vendor_id');
    }

    public function pphTaxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'pph_tax_code_id');
    }

    public function purchaseReturnAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'purchase_return_account_id');
    }

    public function purchaseTaxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'purchase_tax_code_id');
    }

    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'purchase_unit_id');
    }

    public function salesAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'sales_account_id');
    }

    public function salesDiscountAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'sales_discount_account_id');
    }

    public function salesReturnAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'sales_return_account_id');
    }

    public function salesTaxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'sales_tax_code_id');
    }

    public function salesUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'sales_unit_id');
    }

    public function unbilledPurchaseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'unbilled_purchase_account_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(ItemUnit::class, 'item_id');
    }

    public function bundleComponents(): HasMany
    {
        return $this->hasMany(ItemBundleComponent::class, 'item_id');
    }

    public function warehouseBalances(): HasMany
    {
        return $this->hasMany(ItemWarehouseBalance::class, 'item_id');
    }

    public function costLayers(): HasMany
    {
        return $this->hasMany(CostLayer::class, 'item_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ItemBatch::class, 'item_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ItemPrice::class, 'item_id');
    }

    public function vendorPrices(): HasMany
    {
        return $this->hasMany(VendorPrice::class, 'item_id');
    }
}
