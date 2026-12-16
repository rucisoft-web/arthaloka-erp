<?php

use App\Models\CashBank\BankTransfer;
use App\Models\CashBank\CashPayment;
use App\Models\CashBank\CashReceipt;
use App\Models\Inventory\InventoryAdjustment;
use App\Models\Inventory\ItemTransfer;
use App\Models\Inventory\StocktakeOrder;
use App\Models\Inventory\StocktakeResult;
use App\Models\Ledger\ExpenseEntry;
use App\Models\Ledger\JournalEntry;
use App\Models\Ledger\JournalVoucher;
use App\Models\Payroll\Employee;
use App\Models\Payroll\SalaryRecord;
use App\Models\Purchase\GoodsReceipt;
use App\Models\Purchase\PurchaseDownPayment;
use App\Models\Purchase\PurchaseInvoice;
use App\Models\Purchase\PurchaseOrder;
use App\Models\Purchase\PurchasePayment;
use App\Models\Purchase\PurchaseRequest;
use App\Models\Purchase\PurchaseReturn;
use App\Models\Purchase\Vendor;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesDelivery;
use App\Models\Sales\SalesDownPayment;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesQuotation;
use App\Models\Sales\SalesReceipt;
use App\Models\Sales\SalesReturn;

// Dihasilkan dari skema: alias morph untuk source_type / partner_type / *_type.
return [
    'bank_transfer' => BankTransfer::class,
    'cash_payment' => CashPayment::class,
    'cash_receipt' => CashReceipt::class,
    'customer' => Customer::class,
    'employee' => Employee::class,
    'expense_entry' => ExpenseEntry::class,
    'goods_receipt' => GoodsReceipt::class,
    'inventory_adjustment' => InventoryAdjustment::class,
    'item_transfer' => ItemTransfer::class,
    'journal_entry' => JournalEntry::class,
    'journal_voucher' => JournalVoucher::class,
    'purchase_down_payment' => PurchaseDownPayment::class,
    'purchase_invoice' => PurchaseInvoice::class,
    'purchase_order' => PurchaseOrder::class,
    'purchase_payment' => PurchasePayment::class,
    'purchase_request' => PurchaseRequest::class,
    'purchase_return' => PurchaseReturn::class,
    'salary_record' => SalaryRecord::class,
    'sales_delivery' => SalesDelivery::class,
    'sales_down_payment' => SalesDownPayment::class,
    'sales_invoice' => SalesInvoice::class,
    'sales_order' => SalesOrder::class,
    'sales_quotation' => SalesQuotation::class,
    'sales_receipt' => SalesReceipt::class,
    'sales_return' => SalesReturn::class,
    'stocktake_order' => StocktakeOrder::class,
    'stocktake_result' => StocktakeResult::class,
    'vendor' => Vendor::class,
];
