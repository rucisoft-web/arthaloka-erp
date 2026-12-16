<?php

namespace App\Models\Sales;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\IsDocument;
use App\Models\Concerns\PostsWithJournalRule;
use App\Models\Core\Branch;
use App\Models\Core\Currency;
use App\Models\Core\Department;
use App\Models\Core\FobTerm;
use App\Models\Core\NumberFormat;
use App\Models\Core\PaymentTerm;
use App\Models\Core\Project;
use App\Models\Core\ShippingMethod;
use App\Models\Ledger\JournalEntry;
use App\Models\Payroll\Employee;
use App\Models\Tax\TaxTransactionCode;
use App\Models\User;
use App\Services\Posting\Contracts\Postable;
use App\Services\Posting\Rules\SalesInvoiceRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel `sales_invoices`.
 */
class SalesInvoice extends Model implements Postable
{
    use BelongsToCompany, IsDocument, PostsWithJournalRule;

    public const JOURNAL_RULE = SalesInvoiceRule::class;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'exchange_rate' => 'decimal:6',
            'custom_attributes' => 'array',
            'posted_at' => 'datetime',
            'approved_at' => 'datetime',
            'voided_at' => 'datetime',
            'due_date' => 'date',
            'ship_date' => 'date',
            'is_opening_balance' => 'boolean',
            'is_advance_billing' => 'boolean',
            'tax_inclusive' => 'boolean',
            'subtotal' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'dpp_amount' => 'decimal:4',
            'dpp_other_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'luxury_tax_amount' => 'decimal:4',
            'charges_amount' => 'decimal:4',
            'total' => 'decimal:4',
            'printed_at' => 'datetime',
            'emailed_at' => 'datetime',
            'down_payment_amount' => 'decimal:4',
            'returned_amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'balance_due' => 'decimal:4',
            'tax_invoice_date' => 'date',
            'invoice_exchange_date' => 'date',
            'planned_payment_date' => 'date',
        ];
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function fobTerm(): BelongsTo
    {
        return $this->belongsTo(FobTerm::class, 'fob_term_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function numberFormat(): BelongsTo
    {
        return $this->belongsTo(NumberFormat::class, 'number_format_id');
    }

    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class, 'payment_term_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'salesperson_id');
    }

    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class, 'shipping_method_id');
    }

    public function taxTransactionCodeRef(): BelongsTo
    {
        return $this->belongsTo(TaxTransactionCode::class, 'tax_transaction_code', 'code');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function voidedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesInvoiceLine::class, 'sales_invoice_id')->orderBy('line_no');
    }

    public function downPayments(): HasMany
    {
        return $this->hasMany(SalesInvoiceDownPayment::class, 'sales_invoice_id');
    }
}
