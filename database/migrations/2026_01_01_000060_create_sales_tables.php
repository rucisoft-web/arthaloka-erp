<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penjualan (FR-SL-01..10, 13, 15, 16). Relasi "Ambil" disimpan sebagai FK baris sumber
 * (sales_order_line_id, sales_delivery_line_id, ...). Kolom qty_* di baris sumber adalah cache
 * yang dihitung ulang DocumentStatusService dari baris anak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_categories', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('parent_id', 'customer_categories');
            $table->string('name', 100);
            $table->timestamps();
        });

        // Kategori Harga (tingkat harga).
        Schema::create('price_levels', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('name', 60);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('code', 30)->comment('ID Pelanggan');
            $table->string('name', 150);
            $table->ref('category_id', 'customer_categories');
            $table->string('phone', 30)->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('whatsapp', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('fax', 30)->nullable();
            $table->string('website', 150)->nullable();
            // Penjualan
            $table->ref('price_level_id', 'price_levels');
            $table->ref('payment_term_id', 'payment_terms');
            $table->boolean('is_cod')->default(false);
            $table->ref('salesperson_id', 'employees');
            $table->decimal('default_discount_percent', 7, 4)->default(0);
            $table->string('default_description')->nullable();
            $table->ref('default_warehouse_id', 'warehouses');
            $table->currency();
            $table->boolean('is_agent')->default(false)->comment('Trade Portal (rilis berikutnya)');
            // Batas piutang (FR-SL-01, FR-SL-04)
            $table->unsignedSmallInteger('credit_limit_days')->nullable()->comment('Blokir bila ada faktur > n hari');
            $table->decimal('credit_limit_amount', 19, 4)->nullable()->comment('Piutang + pesanan > Rp');
            $table->string('credit_limit_action', 10)->default('warn')->comment('warn | block');
            // Akun khusus (opsional; prioritas setelah akun barang)
            $table->ref('receivable_account_id', 'accounts');
            $table->ref('down_payment_account_id', 'accounts');
            $table->ref('sales_account_id', 'accounts');
            $table->ref('sales_discount_account_id', 'accounts');
            $table->ref('sales_return_account_id', 'accounts');
            $table->ref('cogs_account_id', 'accounts');
            // Pajak (Coretax)
            $table->string('tax_id_type', 10)->default('npwp')->comment('npwp (TIN) | nik | passport | other');
            $table->text('tax_id_number')->nullable()->comment('NPWP 16 digit / NIK, terenkripsi');
            $table->string('tax_name', 150)->nullable()->comment('Nama Wajib Pajak');
            $table->string('nitku', 22)->nullable();
            $table->char('tax_country_code', 3)->default('IDN');
            $table->text('tax_address')->nullable();
            $table->string('tax_transaction_type', 20)->default('faktur_pajak')->comment('faktur_pajak | dokumen_tertentu | ekspor | digunggung');
            $table->char('tax_transaction_code', 2)->nullable();
            $table->foreign('tax_transaction_code')->references('code')->on('tax_transaction_codes');
            $table->text('notes')->nullable();
            $table->json('custom_attributes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'name']);
        });

        // Alamat tagih/kirim untuk pelanggan & pemasok (morph).
        Schema::create('partner_addresses', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->morphs('partner');
            $table->string('type', 10)->default('billing')->comment('billing | shipping | payment');
            $table->string('label', 60)->nullable();
            $table->text('street')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('country', 60)->default('Indonesia');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('partner_contacts', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->morphs('partner');
            $table->string('name', 100);
            $table->string('position', 60)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('mobile', 30)->nullable();
            $table->timestamps();
        });

        // Penyesuaian Harga/Diskon (FR-SL-10).
        Schema::create('item_prices', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('item_id', 'items', false, 'cascade');
            $table->ref('unit_id', 'units');
            $table->ref('price_level_id', 'price_levels', true, 'cascade');
            $table->ref('customer_category_id', 'customer_categories', true, 'cascade');
            $table->ref('branch_id', 'branches', true, 'cascade');
            $table->currency();
            $table->qty('min_qty');
            $table->money('price');
            $table->string('discount_percent', 30)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'item_id', 'effective_from']);
        });

        // ---------- Dokumen ----------

        Schema::create('sales_quotations', function (Blueprint $table) {
            $table->documentHeader(posts: false);
            $table->ref('customer_id', 'customers', false);
            $table->ref('payment_term_id', 'payment_terms');
            $table->date('valid_until')->nullable();
            $table->text('billing_address')->nullable();
            $table->ref('contact_id', 'partner_contacts', true, 'null');
            $table->documentTotals();
        });

        Schema::create('sales_quotation_lines', function (Blueprint $table) {
            $table->documentLine('sales_quotations', 'sales_quotation_id', false);
            $table->pricing();
            $table->qty('qty_ordered')->comment('Cache: sudah diambil Pesanan');
        });

        Schema::create('sales_orders', function (Blueprint $table) {
            $table->documentHeader(posts: false);
            $table->ref('customer_id', 'customers', false);
            $table->ref('payment_term_id', 'payment_terms');
            $table->string('customer_po_number', 50)->nullable();
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();
            $table->ref('contact_id', 'partner_contacts', true, 'null');
            $table->date('ship_date')->nullable();
            $table->ref('shipping_method_id', 'shipping_methods');
            $table->ref('fob_term_id', 'fob_terms');
            $table->boolean('auto_close')->default(false);
            $table->ref('salesperson_id', 'employees');
            $table->documentTotals();
            $table->money('down_payment_used');
        });

        Schema::create('sales_order_lines', function (Blueprint $table) {
            $table->documentLine('sales_orders', 'sales_order_id');
            $table->pricing();
            $table->ref('sales_quotation_line_id', 'sales_quotation_lines', true, 'null');
            $table->ref('salesperson_id', 'employees');
            $table->qty('qty_delivered')->comment('Cache');
            $table->qty('qty_invoiced')->comment('Cache');
        });

        // Pengiriman Pesanan / surat jalan (FR-SL-06). Mengurangi stok; jurnal Barang Terkirim bila aktif.
        Schema::create('sales_deliveries', function (Blueprint $table) {
            $table->documentHeader(multiCurrency: false);
            $table->ref('customer_id', 'customers', false);
            $table->string('customer_po_number', 50)->nullable();
            $table->text('shipping_address')->nullable();
            $table->ref('contact_id', 'partner_contacts', true, 'null');
            $table->ref('shipping_method_id', 'shipping_methods');
            $table->ref('fob_term_id', 'fob_terms');
            $table->string('tracking_number', 60)->nullable();
            $table->timestamp('printed_at')->nullable();
        });

        Schema::create('sales_delivery_lines', function (Blueprint $table) {
            $table->documentLine('sales_deliveries', 'sales_delivery_id');
            $table->ref('sales_order_line_id', 'sales_order_lines', true, 'null');
            $table->ref('sales_quotation_line_id', 'sales_quotation_lines', true, 'null');
            $table->string('serial_or_batch', 80)->nullable();
            $table->decimal('unit_cost', 19, 4)->default(0)->comment('HPP satuan dasar dari InventoryService');
            $table->money('cost_amount');
            $table->qty('qty_invoiced')->comment('Cache');
            $table->qty('qty_returned')->comment('Cache');
        });

        // Uang Muka Penjualan (FR-SL-05).
        Schema::create('sales_down_payments', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('customer_id', 'customers', false);
            $table->ref('sales_order_id', 'sales_orders', true, 'null');
            $table->ref('payment_term_id', 'payment_terms');
            $table->date('due_date')->nullable();
            $table->string('customer_po_number', 50)->nullable();
            $table->text('billing_address')->nullable();
            $table->ref('tax_code_id', 'tax_codes');
            $table->boolean('tax_inclusive')->default(false);
            $table->money('dpp_amount');
            $table->money('dpp_other_amount');
            $table->money('tax_amount');
            $table->money('total');
            $table->money('used_amount')->comment('Terpakai di faktur / retur');
            $table->money('paid_amount');
            $table->date('tax_invoice_date')->nullable();
            $table->string('tax_invoice_number', 30)->nullable();
            $table->char('tax_transaction_code', 2)->nullable();
        });

        // Faktur Penjualan (FR-SL-07, 15, 16).
        Schema::create('sales_invoices', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('customer_id', 'customers', false);
            $table->ref('payment_term_id', 'payment_terms');
            $table->date('due_date');
            $table->string('customer_po_number', 50)->nullable();
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();
            $table->date('ship_date')->nullable();
            $table->ref('shipping_method_id', 'shipping_methods');
            $table->ref('fob_term_id', 'fob_terms');
            $table->ref('salesperson_id', 'employees')->comment('Penjual Utama');
            $table->boolean('is_opening_balance')->default(false)->comment('Saldo awal piutang');
            $table->boolean('is_advance_billing')->default(false)->comment('Faktur Dimuka: stok berkurang saat pengiriman');
            $table->documentTotals();
            $table->money('down_payment_amount')->comment('Pemotongan uang muka');
            $table->money('returned_amount');
            $table->money('paid_amount');
            $table->money('balance_due')->comment('Sisa piutang (cache)');
            // Faktur pajak / Coretax
            $table->date('tax_invoice_date')->nullable();
            $table->string('tax_transaction_type', 20)->default('faktur_pajak')->comment('faktur_pajak | dokumen_tertentu | ekspor | digunggung');
            $table->char('tax_transaction_code', 2)->nullable()->comment('01, 02, 04 DPP nilai lain, 05, 10 ...');
            $table->foreign('tax_transaction_code')->references('code')->on('tax_transaction_codes');
            $table->string('tax_additional_info', 100)->nullable()->comment('Keterangan tambahan / cap fasilitas');
            $table->string('tax_invoice_number', 30)->nullable()->comment('NSFP dari Coretax');
            // Tukar Faktur (FR-SL-15)
            $table->date('invoice_exchange_date')->nullable();
            $table->date('planned_payment_date')->nullable();
            $table->index(['company_id', 'customer_id', 'status'], 'sales_invoices_customer_idx');
            $table->index(['company_id', 'due_date']);
        });

        Schema::create('sales_invoice_lines', function (Blueprint $table) {
            $table->documentLine('sales_invoices', 'sales_invoice_id');
            $table->pricing();
            $table->ref('sales_order_line_id', 'sales_order_lines', true, 'null');
            $table->ref('sales_delivery_line_id', 'sales_delivery_lines', true, 'null');
            $table->ref('salesperson_id', 'employees');
            $table->ref('account_id', 'accounts')->comment('Akun pendapatan bila bukan barang');
            $table->boolean('defer_revenue')->default(false);
            $table->string('serial_or_batch', 80)->nullable();
            $table->decimal('unit_cost', 19, 4)->default(0);
            $table->money('cost_amount');
            $table->qty('qty_returned')->comment('Cache');
        });

        Schema::create('sales_invoice_down_payments', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('sales_invoice_id', 'sales_invoices', false, 'cascade');
            $table->ref('sales_down_payment_id', 'sales_down_payments', false);
            $table->money('amount')->comment('DPP yang dipotong');
            $table->money('tax_amount');
        });

        // Penerimaan Penjualan (FR-SL-08).
        Schema::create('sales_receipts', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('customer_id', 'customers', false);
            $table->ref('bank_account_id', 'bank_accounts', false);
            $table->string('voucher_number', 40)->nullable()->comment('Nomor Bukti Kas/Bank');
            $table->string('payment_method', 20)->default('transfer')->comment('cash, cheque, transfer, edc, debit_card, credit_card, qris, payment_link, virtual_account, ewallet, other');
            $table->string('cheque_number', 40)->nullable();
            $table->date('cheque_date')->nullable();
            $table->money('amount')->comment('Nilai pembayaran diterima');
            $table->money('bank_charge_amount');
            $table->money('used_credit_amount')->comment('Pakai kredit / saldo uang muka');
        });

        Schema::create('sales_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('sales_receipt_id', 'sales_receipts', false, 'cascade');
            $table->ref('sales_invoice_id', 'sales_invoices', true);
            $table->ref('sales_down_payment_id', 'sales_down_payments', true);
            $table->money('amount')->comment('Pelunasan');
            $table->money('discount_amount')->comment('Diskon pembayaran awal');
            $table->ref('discount_account_id', 'accounts');
            $table->ref('pph_tax_code_id', 'tax_codes')->comment('PPh 23 dipotong pelanggan');
            $table->money('pph_amount');
            $table->string('withholding_slip_number', 40)->nullable()->comment('No bukti potong dari pelanggan');
            $table->money('fx_gain_loss')->comment('Selisih kurs terealisasi');
        });

        // Retur Penjualan (FR-SL-09).
        Schema::create('sales_returns', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('customer_id', 'customers', false);
            $table->string('return_source', 15)->default('invoice')->comment('invoice | delivery | none | down_payment');
            $table->ref('sales_invoice_id', 'sales_invoices', true);
            $table->ref('sales_delivery_id', 'sales_deliveries', true);
            $table->ref('sales_down_payment_id', 'sales_down_payments', true);
            $table->string('goods_returned', 10)->default('all')->comment('all | none | partial');
            $table->text('from_address')->nullable();
            $table->documentTotals();
            $table->string('settlement', 15)->default('receivable')->comment('receivable | credit_balance');
            $table->date('tax_invoice_date')->nullable()->comment('Faktur pajak yang diretur');
            $table->string('tax_invoice_number', 30)->nullable();
            $table->string('return_document_number', 40)->nullable()->comment('No dokumen retur (Coretax)');
        });

        Schema::create('sales_return_lines', function (Blueprint $table) {
            $table->documentLine('sales_returns', 'sales_return_id');
            $table->pricing();
            $table->ref('sales_invoice_line_id', 'sales_invoice_lines', true, 'null');
            $table->ref('sales_delivery_line_id', 'sales_delivery_lines', true, 'null');
            $table->boolean('restock')->default(true);
            $table->string('serial_or_batch', 80)->nullable();
            $table->decimal('unit_cost', 19, 4)->default(0);
            $table->money('cost_amount');
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            foreach (['sales_return_lines', 'sales_returns', 'sales_receipt_allocations', 'sales_receipts',
                'sales_invoice_down_payments', 'sales_invoice_lines', 'sales_invoices', 'sales_down_payments',
                'sales_delivery_lines', 'sales_deliveries', 'sales_order_lines', 'sales_orders',
                'sales_quotation_lines', 'sales_quotations', 'item_prices', 'partner_contacts', 'partner_addresses',
                'customers', 'price_levels', 'customer_categories'] as $t) {
                Schema::dropIfExists($t);
            }
        });
    }
};
