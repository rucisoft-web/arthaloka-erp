<?php

namespace App\Models\Sales;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Core\Currency;
use App\Models\Core\PaymentTerm;
use App\Models\Inventory\Warehouse;
use App\Models\Ledger\Account;
use App\Models\Payroll\Employee;
use App\Models\Tax\TaxTransactionCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `customers`.
 */
class Customer extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_cod' => 'boolean',
            'default_discount_percent' => 'decimal:4',
            'is_agent' => 'boolean',
            'credit_limit_amount' => 'decimal:4',
            'tax_id_number' => 'encrypted',
            'custom_attributes' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CustomerCategory::class, 'category_id');
    }

    public function cogsAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cogs_account_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function defaultWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'default_warehouse_id');
    }

    public function downPaymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'down_payment_account_id');
    }

    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class, 'payment_term_id');
    }

    public function priceLevel(): BelongsTo
    {
        return $this->belongsTo(PriceLevel::class, 'price_level_id');
    }

    public function receivableAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'receivable_account_id');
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

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'salesperson_id');
    }

    public function taxTransactionCodeRef(): BelongsTo
    {
        return $this->belongsTo(TaxTransactionCode::class, 'tax_transaction_code', 'code');
    }
}
