<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kas & Bank (FR-CB-01..06, FR-IT-01). Integrasi bank generik: BCA di rilis 1, BJB dapat ditambah
 * cukup dengan driver baru (bank_code + integration_driver), tanpa ubah skema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('account_id', 'accounts', false)->comment('Akun COA bertipe cash_bank');
            $table->ref('branch_id', 'branches');
            $table->string('kind', 10)->default('bank')->comment('cash | petty_cash | bank | deposit');
            $table->string('bank_code', 20)->nullable()->comment('BCA, BJB, BRI, MANDIRI, ...');
            $table->string('bank_branch', 100)->nullable();
            $table->text('account_number')->nullable()->comment('Terenkripsi');
            $table->string('account_holder', 150)->nullable();
            $table->currency();
            $table->string('integration_driver', 30)->nullable()->comment('bca_api, bca_klikbisnis_csv, bjb_csv, generic_csv');
            $table->text('integration_config')->nullable()->comment('Kredensial API terenkripsi');
            $table->timestamp('last_synced_at')->nullable();
            $table->money('petty_cash_limit')->comment('Plafon kas kecil (imprest)');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'account_id']);
        });

        // Penerimaan non-penjualan (FR-CB-01).
        Schema::create('cash_receipts', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('bank_account_id', 'bank_accounts', false);
            $table->string('voucher_number', 40)->nullable()->comment('Nomor Bukti Kas/Bank per akun');
            $table->string('payer_name', 150)->nullable()->comment('Pemberi');
            $table->string('cheque_number', 40)->nullable();
            $table->date('cheque_date')->nullable();
            $table->money('amount');
        });

        Schema::create('cash_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('cash_receipt_id', 'cash_receipts', false, 'cascade');
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->ref('account_id', 'accounts', false);
            $table->money('amount');
            $table->dimensions(false);
            $table->string('partner_type', 20)->nullable();
            $table->unsignedBigInteger('partner_id')->nullable();
            $table->string('memo')->nullable();
        });

        // Pembayaran non-pembelian, termasuk bon kas kecil (FR-CB-02).
        Schema::create('cash_payments', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('bank_account_id', 'bank_accounts', false);
            $table->string('voucher_number', 40)->nullable()->comment('Nomor Bukti Kas/Bank per akun');
            $table->string('payee_name', 150)->nullable()->comment('Penerima');
            $table->string('payment_method', 20)->default('cash');
            $table->string('cheque_number', 40)->nullable();
            $table->date('cheque_date')->nullable();
            $table->boolean('is_petty_cash_replenishment')->default(false)->comment('Rekap penggantian kas kecil');
            $table->money('amount');
        });

        Schema::create('cash_payment_lines', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('cash_payment_id', 'cash_payments', false, 'cascade');
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->ref('account_id', 'accounts', false);
            $table->money('amount');
            $table->dimensions(false);
            $table->string('partner_type', 20)->nullable();
            $table->unsignedBigInteger('partner_id')->nullable();
            $table->string('petty_voucher_number', 40)->nullable()->comment('Nomor bon kas kecil per baris');
            $table->string('source_type', 60)->nullable()->comment('Ambil dari: expense_entry, salary_record, withholding_slip');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('memo')->nullable();
        });

        // Transfer Bank (FR-CB-03), termasuk beda mata uang.
        Schema::create('bank_transfers', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('from_bank_account_id', 'bank_accounts', false);
            $table->ref('to_bank_account_id', 'bank_accounts', false);
            $table->money('amount')->comment('Nilai keluar (mata uang akun asal)');
            $table->money('to_amount')->comment('Nilai masuk (mata uang akun tujuan)');
            $table->decimal('to_exchange_rate', 19, 6)->default(1);
        });

        Schema::create('bank_transfer_charges', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('bank_transfer_id', 'bank_transfers', false, 'cascade');
            $table->ref('account_id', 'accounts', false);
            $table->string('charged_to', 10)->default('sender')->comment('sender | receiver');
            $table->money('amount');
            $table->string('memo')->nullable();
        });

        // Rekening Koran (FR-CB-05): mutasi dari API atau berkas.
        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('bank_account_id', 'bank_accounts', false, 'cascade');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('source', 10)->comment('api | file');
            $table->string('file_name')->nullable();
            $table->money('opening_balance');
            $table->money('closing_balance');
            $table->ref('imported_by', 'users', true, 'null');
            $table->timestamps();
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('bank_statement_id', 'bank_statements', false, 'cascade');
            $table->ref('bank_account_id', 'bank_accounts', false, 'cascade');
            $table->date('date');
            $table->string('description')->nullable();
            $table->string('reference', 100)->nullable();
            $table->money('debit')->comment('Uang keluar');
            $table->money('credit')->comment('Uang masuk');
            $table->decimal('balance', 19, 4)->nullable();
            $table->string('external_id', 64)->comment('Hash unik baris mutasi untuk cegah impor ganda');
            $table->string('match_status', 15)->default('unmatched')->comment('unmatched | matched | created | ignored');
            $table->ref('journal_line_id', 'journal_lines', true, 'null');
            $table->timestamps();
            $table->unique(['bank_account_id', 'external_id']);
            $table->index(['company_id', 'bank_account_id', 'date']);
        });

        // Rekonsiliasi Bank (FR-CB-04).
        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('bank_account_id', 'bank_accounts', false, 'cascade');
            $table->date('statement_date');
            $table->money('statement_balance');
            $table->money('book_balance');
            $table->money('deposits_in_transit');
            $table->money('outstanding_cheques');
            $table->money('difference');
            $table->string('status', 15)->default('draft')->comment('draft | completed');
            $table->ref('completed_by', 'users', true, 'null');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        // Baris jurnal yang ditandai cleared. Satu baris jurnal hanya bisa direkonsiliasi sekali.
        Schema::create('bank_reconciliation_items', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('bank_reconciliation_id', 'bank_reconciliations', false, 'cascade');
            $table->ref('journal_line_id', 'journal_lines', false, 'cascade');
            $table->ref('bank_statement_line_id', 'bank_statement_lines', true, 'null');
            $table->date('cleared_date');
            $table->unique('journal_line_id');
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            foreach (['bank_reconciliation_items', 'bank_reconciliations', 'bank_statement_lines', 'bank_statements',
                'bank_transfer_charges', 'bank_transfers', 'cash_payment_lines', 'cash_payments', 'cash_receipt_lines',
                'cash_receipts', 'bank_accounts'] as $t) {
                Schema::dropIfExists($t);
            }
        });
    }
};
