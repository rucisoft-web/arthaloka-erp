<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pembelian (FR-PU-01..11, 14..16).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_categories', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('code', 30)->comment('ID Pemasok');
            $table->string('name', 150);
            $table->ref('category_id', 'vendor_categories');
            $table->string('vendor_type', 15)->default('company')->comment('individual | company | government');
            $table->string('phone', 30)->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 150)->nullable();
            $table->ref('payment_term_id', 'payment_terms');
            $table->boolean('is_cod')->default(false);
            $table->decimal('default_discount_percent', 7, 4)->default(0);
            $table->string('default_description')->nullable();
            $table->currency();
            $table->ref('payable_account_id', 'accounts');
            $table->ref('down_payment_account_id', 'accounts');
            $table->ref('purchase_account_id', 'accounts');
            // Pajak
            $table->string('tax_id_type', 10)->default('npwp')->comment('npwp | nik | passport | other');
            $table->text('tax_id_number')->nullable()->comment('Terenkripsi');
            $table->string('tax_name', 150)->nullable();
            $table->string('nitku', 22)->nullable();
            $table->text('tax_address')->nullable();
            $table->boolean('is_pkp')->default(false);
            $table->string('tax_transaction_type', 25)->default('faktur_pajak')->comment('faktur_pajak | impor | perolehan_dn | tidak_dikreditkan | digunggung');
            $table->ref('default_pph_tax_code_id', 'tax_codes')->comment('PPh 23/4(2) yang biasa dipotong');
            $table->text('notes')->nullable();
            $table->json('custom_attributes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'name']);
        });

        Schema::create('vendor_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('vendor_id', 'vendors', false, 'cascade');
            $table->string('bank_name', 60);
            $table->text('account_number')->comment('Terenkripsi');
            $table->string('account_holder', 150);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('vendor_branch', function (Blueprint $table) {
            $table->ref('vendor_id', 'vendors', false, 'cascade');
            $table->ref('branch_id', 'branches', false, 'cascade');
            $table->primary(['vendor_id', 'branch_id']);
        });

        // Harga Pemasok (FR-PU-03).
        Schema::create('vendor_prices', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('vendor_id', 'vendors', false, 'cascade');
            $table->ref('item_id', 'items', false, 'cascade');
            $table->ref('unit_id', 'units');
            $table->currency();
            $table->qty('min_qty');
            $table->money('price');
            $table->string('discount_percent', 30)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'vendor_id', 'item_id']);
        });

        // FK yang tertunda dari migrasi sebelumnya.
        Schema::table('items', function (Blueprint $table) {
            $table->foreign('main_vendor_id')->references('id')->on('vendors')->nullOnDelete();
        });
        Schema::table('expense_entries', function (Blueprint $table) {
            $table->foreign('vendor_id')->references('id')->on('vendors')->nullOnDelete();
        });

        // ---------- Dokumen ----------

        // Permintaan Barang (FR-PU-04).
        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->documentHeader(posts: false, multiCurrency: false);
            $table->string('request_type', 10)->default('purchase')->comment('purchase | transfer');
            $table->money('estimated_total');
            $table->string('close_reason')->nullable();
        });

        Schema::create('purchase_request_lines', function (Blueprint $table) {
            $table->documentLine('purchase_requests', 'purchase_request_id');
            $table->date('required_date')->nullable();
            $table->money('estimated_price');
            $table->qty('qty_ordered')->comment('Cache');
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->documentHeader(posts: false);
            $table->ref('vendor_id', 'vendors', false);
            $table->ref('payment_term_id', 'payment_terms');
            $table->ref('vendor_bank_account_id', 'vendor_bank_accounts', true, 'null');
            $table->text('ship_to_address')->nullable();
            $table->date('ship_date')->nullable()->comment('Tanggal kirim yang diharapkan');
            $table->ref('shipping_method_id', 'shipping_methods');
            $table->ref('fob_term_id', 'fob_terms');
            $table->boolean('auto_close')->default(false);
            $table->documentTotals();
            $table->money('down_payment_used');
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->documentLine('purchase_orders', 'purchase_order_id');
            $table->pricing();
            $table->ref('purchase_request_line_id', 'purchase_request_lines', true, 'null');
            $table->ref('sales_order_line_id', 'sales_order_lines', true, 'null');
            $table->qty('qty_received')->comment('Cache');
            $table->qty('qty_invoiced')->comment('Cache');
        });

        // Penerimaan Barang (FR-PU-07): Persediaan vs Barang Diterima Belum Ditagih.
        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('vendor_id', 'vendors', false);
            $table->string('vendor_delivery_number', 50)->nullable()->comment('No Terima / surat jalan pemasok');
            $table->text('address')->nullable();
            $table->date('ship_date')->nullable();
            $table->ref('shipping_method_id', 'shipping_methods');
            $table->ref('fob_term_id', 'fob_terms');
            $table->timestamp('printed_at')->nullable();
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table) {
            $table->documentLine('goods_receipts', 'goods_receipt_id');
            $table->ref('purchase_order_line_id', 'purchase_order_lines', true, 'null');
            $table->money('unit_price')->comment('Harga dari PO untuk nilai persediaan sementara');
            $table->money('line_total');
            $table->string('serial_or_batch', 80)->nullable();
            $table->date('expiry_date')->nullable();
            $table->qty('qty_invoiced')->comment('Cache');
            $table->qty('qty_returned')->comment('Cache');
        });

        Schema::create('purchase_down_payments', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('vendor_id', 'vendors', false);
            $table->ref('purchase_order_id', 'purchase_orders', true, 'null');
            $table->ref('payment_term_id', 'payment_terms');
            $table->date('due_date')->nullable();
            $table->string('vendor_invoice_number', 50)->nullable();
            $table->ref('vendor_bank_account_id', 'vendor_bank_accounts', true, 'null');
            $table->ref('tax_code_id', 'tax_codes');
            $table->boolean('tax_inclusive')->default(false);
            $table->money('dpp_amount');
            $table->money('tax_amount');
            $table->money('total');
            $table->money('used_amount');
            $table->money('paid_amount');
            $table->string('tax_invoice_number', 30)->nullable();
            $table->date('tax_invoice_date')->nullable();
        });

        // Faktur Pembelian (FR-PU-08, 15, 16).
        Schema::create('purchase_invoices', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('vendor_id', 'vendors', false);
            $table->string('vendor_invoice_number', 50)->nullable()->comment('No Faktur pemasok');
            $table->ref('payment_term_id', 'payment_terms');
            $table->date('due_date');
            $table->ref('vendor_bank_account_id', 'vendor_bank_accounts', true, 'null');
            $table->text('address')->nullable();
            $table->date('ship_date')->nullable();
            $table->ref('shipping_method_id', 'shipping_methods');
            $table->ref('fob_term_id', 'fob_terms');
            $table->string('invoice_kind', 10)->default('goods')->comment('goods | expense: bedakan faktur barang vs jasa/biaya');
            $table->boolean('is_opening_balance')->default(false)->comment('Saldo awal utang');
            $table->boolean('is_advance_billing')->default(false)->comment('Tagihan Dimuka');
            $table->documentTotals();
            $table->money('down_payment_amount');
            $table->money('returned_amount');
            $table->money('paid_amount');
            $table->money('balance_due');
            // Faktur pajak masukan
            $table->string('tax_transaction_type', 25)->default('faktur_pajak')->comment('faktur_pajak | impor | perolehan_dn | tidak_dikreditkan | digunggung');
            $table->char('tax_transaction_code', 2)->nullable();
            $table->foreign('tax_transaction_code')->references('code')->on('tax_transaction_codes');
            $table->string('tax_invoice_number', 30)->nullable();
            $table->date('tax_invoice_date')->nullable();
            $table->index(['company_id', 'vendor_id', 'status'], 'purchase_invoices_vendor_idx');
            $table->index(['company_id', 'due_date']);
            $table->index(['company_id', 'vendor_id', 'vendor_invoice_number'], 'purchase_invoices_vinv_idx');
        });

        Schema::create('purchase_invoice_lines', function (Blueprint $table) {
            $table->documentLine('purchase_invoices', 'purchase_invoice_id');
            $table->pricing();
            $table->ref('purchase_order_line_id', 'purchase_order_lines', true, 'null');
            $table->ref('goods_receipt_line_id', 'goods_receipt_lines', true, 'null');
            $table->ref('account_id', 'accounts')->comment('Akun beban bila jasa/non persediaan');
            $table->money('landed_cost_amount')->comment('Alokasi biaya tambahan ke HPP');
            $table->string('serial_or_batch', 80)->nullable();
            $table->date('expiry_date')->nullable();
            $table->qty('qty_returned')->comment('Cache');
        });

        Schema::create('purchase_invoice_down_payments', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('purchase_invoice_id', 'purchase_invoices', false, 'cascade');
            $table->ref('purchase_down_payment_id', 'purchase_down_payments', false);
            $table->money('amount');
            $table->money('tax_amount');
        });

        // Pembayaran Pembelian (FR-PU-09).
        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('vendor_id', 'vendors', false);
            $table->ref('bank_account_id', 'bank_accounts', false);
            $table->string('voucher_number', 40)->nullable()->comment('Nomor Bukti Kas/Bank');
            $table->string('payment_method', 20)->default('transfer');
            $table->string('cheque_number', 40)->nullable();
            $table->date('cheque_date')->nullable();
            $table->money('amount');
            $table->money('bank_charge_amount');
        });

        Schema::create('purchase_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('purchase_payment_id', 'purchase_payments', false, 'cascade');
            $table->ref('purchase_invoice_id', 'purchase_invoices', true);
            $table->ref('purchase_down_payment_id', 'purchase_down_payments', true);
            $table->ref('expense_entry_id', 'expense_entries', true);
            $table->money('amount');
            $table->money('discount_amount');
            $table->ref('discount_account_id', 'accounts');
            $table->ref('pph_tax_code_id', 'tax_codes')->comment('PPh 23/4(2) dipotong: membuat bukti potong');
            $table->money('pph_base_amount');
            $table->money('pph_amount');
            $table->money('fx_gain_loss');
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('vendor_id', 'vendors', false);
            $table->string('return_source', 15)->default('invoice')->comment('invoice | receipt | none | down_payment');
            $table->ref('purchase_invoice_id', 'purchase_invoices', true);
            $table->ref('goods_receipt_id', 'goods_receipts', true);
            $table->ref('purchase_down_payment_id', 'purchase_down_payments', true);
            $table->text('to_address')->nullable();
            $table->documentTotals();
            $table->string('settlement', 15)->default('payable')->comment('payable | claim');
            $table->date('tax_invoice_date')->nullable();
            $table->string('tax_invoice_number', 30)->nullable();
            $table->string('return_document_number', 40)->nullable();
        });

        Schema::create('purchase_return_lines', function (Blueprint $table) {
            $table->documentLine('purchase_returns', 'purchase_return_id');
            $table->pricing();
            $table->ref('purchase_invoice_line_id', 'purchase_invoice_lines', true, 'null');
            $table->ref('goods_receipt_line_id', 'goods_receipt_lines', true, 'null');
            $table->string('serial_or_batch', 80)->nullable();
            $table->decimal('unit_cost', 19, 4)->default(0);
            $table->money('cost_amount');
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            Schema::table('expense_entries', fn (Blueprint $t) => $t->dropForeign(['vendor_id']));
            Schema::table('items', fn (Blueprint $t) => $t->dropForeign(['main_vendor_id']));
            foreach (['purchase_return_lines', 'purchase_returns', 'purchase_payment_allocations', 'purchase_payments',
                'purchase_invoice_down_payments', 'purchase_invoice_lines', 'purchase_invoices', 'purchase_down_payments',
                'goods_receipt_lines', 'goods_receipts', 'purchase_order_lines', 'purchase_orders',
                'purchase_request_lines', 'purchase_requests', 'vendor_prices', 'vendor_branch', 'vendor_bank_accounts',
                'vendors', 'vendor_categories'] as $t) {
                Schema::dropIfExists($t);
            }
        });
    }
};
