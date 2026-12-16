<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Buku Besar: COA, periode, jurnal, pemetaan akun default, tutup buku.
 * SRS 3.2 (FR-GL), FR-CO-12, FR-ST-05, FR-ST-13, 3.15, 5.3 PostingService.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Akun Perkiraan berjenjang (FR-GL-01..03).
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('parent_id', 'accounts');
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('name_en', 150)->nullable();
            $table->string('type', 30)->comment('cash_bank, receivable, inventory, other_current_asset, fixed_asset, accum_depreciation, other_asset, payable, other_current_liability, long_term_liability, equity, revenue, cogs, expense, other_income, other_expense');
            $table->char('normal_balance', 1)->comment('D atau K');
            $table->currency();
            $table->boolean('is_header')->default(false)->comment('Akun induk tidak dapat diposting');
            $table->unsignedTinyInteger('level')->default(1);
            $table->string('cash_flow_category', 30)->nullable()->comment('operating, investing, financing, income_tax, discontinued (PSAK 118)');
            $table->string('report_group', 60)->nullable()->comment('Pos laporan SAK EMKM, mis. kas_setara_kas, piutang_usaha, persediaan, aset_tetap, utang_usaha, utang_bank, modal, saldo_laba, pendapatan, beban');
            $table->string('fiscal_correction', 20)->nullable()->comment('none, positive, negative: untuk rekonsiliasi fiskal');
            $table->string('system_key', 60)->nullable()->comment('Penanda akun sistem, mis. retained_earnings');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'type']);
        });

        // Akun default per fitur (FR-ST-13); key mis. sales.revenue, purchase.unbilled, inventory.adjustment.
        Schema::create('account_mappings', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('key', 60);
            $table->ref('account_id', 'accounts', false);
            $table->timestamps();
            $table->unique(['company_id', 'key']);
        });

        Schema::create('fiscal_years', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->unsignedSmallInteger('year');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 10)->default('open')->comment('open | closed');
            $table->unsignedBigInteger('closing_journal_entry_id')->nullable();
            $table->ref('closed_by', 'users', true, 'null');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'year']);
        });

        // Periode bulanan & Proses Akhir Bulan (FR-CO-12).
        Schema::create('fiscal_periods', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('fiscal_year_id', 'fiscal_years', false, 'cascade');
            $table->unsignedTinyInteger('period')->comment('1..12');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 10)->default('open')->comment('open | closed');
            $table->json('month_end_steps')->nullable()->comment('Status langkah: depreciation, fx_revaluation, cost_recalc, ...');
            $table->ref('closed_by', 'users', true, 'null');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'fiscal_year_id', 'period']);
            $table->index(['company_id', 'start_date', 'end_date']);
        });

        /*
         * Jurnal. Hanya ditulis oleh PostingService (SRS 5.3).
         * source_type/source_id = dokumen asal (morph). Jurnal manual: source = journal_vouchers.
         */
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('branch_id', 'branches');
            $table->string('number', 40);
            $table->date('date');
            $table->ref('fiscal_period_id', 'fiscal_periods');
            $table->string('source_type', 60)->comment('Morph alias, mis. sales_invoice');
            $table->unsignedBigInteger('source_id');
            $table->string('source_number', 40)->nullable()->comment('No. Trans dokumen sumber');
            $table->string('description')->nullable();
            $table->money('total_debit');
            $table->money('total_credit');
            $table->boolean('is_closing')->default(false)->comment('Jurnal tutup buku tahunan');
            $table->boolean('is_reversal')->default(false);
            $table->ref('reversed_entry_id', 'journal_entries', true, 'null');
            $table->ref('created_by', 'users', true, 'null');
            $table->timestamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'date']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('journal_entry_id', 'journal_entries', false, 'cascade');
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->ref('account_id', 'accounts', false);
            $table->date('date')->comment('Denormalisasi untuk laporan cepat');
            $table->money('debit')->comment('Dalam mata uang dasar (IDR)');
            $table->money('credit');
            $table->currency();
            $table->rate();
            $table->money('amount_fc')->comment('Nilai valas bertanda (+ debit / - kredit)');
            $table->dimensions();
            $table->string('partner_type', 20)->nullable()->comment('customer | vendor | employee');
            $table->unsignedBigInteger('partner_id')->nullable();
            $table->string('source_line_type', 60)->nullable();
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->string('memo')->nullable();
            $table->index(['company_id', 'account_id', 'date']);
            $table->index(['company_id', 'date']);
            $table->index(['company_id', 'partner_type', 'partner_id', 'date'], 'journal_lines_partner_idx');
        });

        // Saldo awal akun per dimensi (wizard awal FR-CO-02).
        Schema::create('opening_balances', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('account_id', 'accounts', false, 'cascade');
            $table->ref('branch_id', 'branches');
            $table->ref('department_id', 'departments');
            $table->ref('project_id', 'projects');
            $table->date('date');
            $table->money('debit');
            $table->money('credit');
            $table->money('amount_fc');
            $table->ref('journal_entry_id', 'journal_entries', true, 'null');
            $table->timestamps();
        });

        // Jurnal Umum manual (FR-GL-04): dokumen sumber bagi journal_entries.
        Schema::create('journal_vouchers', function (Blueprint $table) {
            $table->documentHeader();
            $table->string('transaction_type', 30)->default('general')->comment('Tipe Transaksi: general, adjustment, opening, ...');
        });

        Schema::create('journal_voucher_lines', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('journal_voucher_id', 'journal_vouchers', false, 'cascade');
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->ref('account_id', 'accounts', false);
            $table->money('debit');
            $table->money('credit');
            $table->dimensions(false);
            $table->string('partner_type', 20)->nullable();
            $table->unsignedBigInteger('partner_id')->nullable();
            $table->string('memo')->nullable();
        });

        // Pencatatan Beban (FR-GL-05): beban dengan akun utang beban, dibayar kemudian lewat Pembayaran.
        Schema::create('expense_entries', function (Blueprint $table) {
            $table->documentHeader();
            $table->ref('payable_account_id', 'accounts', false)->comment('Hutang Beban');
            $table->date('due_date')->nullable();
            $table->unsignedBigInteger('vendor_id')->nullable()->comment('FK ditambahkan di migrasi pembelian');
            $table->money('total');
            $table->money('paid_amount');
        });

        Schema::create('expense_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('expense_entry_id', 'expense_entries', false, 'cascade');
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->ref('account_id', 'accounts', false);
            $table->money('amount');
            $table->unsignedBigInteger('tax_code_id')->nullable();
            $table->dimensions(false);
            $table->string('memo')->nullable();
        });

        // Transaksi Berulang & Favorit (FR-G-10, FR-CO-11): sewa dibayar di muka, PPh 25 bulanan.
        Schema::create('recurring_transactions', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('name', 100);
            $table->string('document_type', 60);
            $table->json('template')->comment('Isi dokumen yang akan dibuat');
            $table->boolean('is_favorite_only')->default(false)->comment('true = hanya Transaksi Favorit, tanpa jadwal');
            $table->string('frequency', 10)->nullable()->comment('daily | weekly | monthly');
            $table->unsignedSmallInteger('interval')->default(1);
            $table->unsignedTinyInteger('day_of_month')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->date('next_run_date')->nullable();
            $table->string('create_as', 10)->default('draft')->comment('draft | posted');
            $table->timestamp('last_run_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->ref('created_by', 'users', true, 'null');
            $table->timestamps();
            $table->index(['company_id', 'is_active', 'next_run_date']);
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            foreach (['recurring_transactions', 'expense_entry_lines', 'expense_entries', 'journal_voucher_lines',
                'journal_vouchers', 'journal_lines', 'journal_entries', 'fiscal_periods', 'fiscal_years',
                'opening_balances', 'account_mappings', 'accounts'] as $t) {
                Schema::dropIfExists($t);
            }
        });
    }
};
