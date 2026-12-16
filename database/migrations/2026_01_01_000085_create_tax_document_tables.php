<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pelaporan pajak: faktur pajak keluaran/masukan, bukti potong PPh, ekspor XML Coretax
 * (FR-TX-02..08). Tabel ini adalah sumber laporan Daftar PPN, Rekap SPT Masa PPN,
 * Daftar Bukti Potong, dan ekualisasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coretax_exports', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('branch_id', 'branches');
            $table->string('type', 20)->comment('efaktur_output | efaktur_return | ebupot_unifikasi | ebupot_21');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->unsignedInteger('document_count')->default(0);
            $table->string('file_path')->nullable();
            $table->string('status', 15)->default('generated')->comment('generated | uploaded | response_imported');
            $table->string('response_file_path')->nullable()->comment('Impor balik NSFP / status persetujuan');
            $table->timestamp('response_imported_at')->nullable();
            $table->ref('created_by', 'users', true, 'null');
            $table->timestamps();
            $table->index(['company_id', 'type', 'period_year', 'period_month'], 'coretax_exports_period_idx');
        });

        // Faktur pajak keluaran (output) & masukan (input), satu baris per faktur pajak.
        Schema::create('tax_invoices', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('branch_id', 'branches');
            $table->string('direction', 6)->comment('output | input');
            $table->string('kind', 10)->default('normal')->comment('normal | return | replacement | cancel');
            $table->string('source_type', 60)->comment('sales_invoice, sales_down_payment, sales_return, purchase_invoice, ...');
            $table->unsignedBigInteger('source_id');
            $table->string('partner_type', 20);
            $table->unsignedBigInteger('partner_id');
            $table->string('tax_invoice_number', 30)->nullable()->comment('NSFP');
            $table->date('tax_invoice_date');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->char('transaction_code', 2)->nullable();
            $table->foreign('transaction_code')->references('code')->on('tax_transaction_codes');
            $table->string('additional_info', 100)->nullable();
            $table->string('counterparty_id_type', 10)->comment('npwp | nik | passport | other');
            $table->text('counterparty_tax_id')->nullable()->comment('Terenkripsi');
            $table->string('counterparty_nitku', 22)->nullable();
            $table->string('counterparty_name', 150);
            $table->text('counterparty_address')->nullable();
            $table->money('dpp_amount');
            $table->money('dpp_other_amount');
            $table->money('ppn_amount');
            $table->money('ppnbm_amount');
            $table->ref('replaces_tax_invoice_id', 'tax_invoices', true, 'null');
            // Masukan
            $table->boolean('is_creditable')->default(true);
            $table->unsignedSmallInteger('credit_period_year')->nullable();
            $table->unsignedTinyInteger('credit_period_month')->nullable();
            // Coretax
            $table->string('status', 15)->default('draft')->comment('draft | exported | approved | rejected | credited | cancelled');
            $table->ref('coretax_export_id', 'coretax_exports', true, 'null');
            $table->string('coretax_reference', 60)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'direction', 'period_year', 'period_month'], 'tax_invoices_period_idx');
            $table->index(['source_type', 'source_id']);
        });

        // Bukti potong PPh 21/22/23/4(2)/15 (FR-TX-06).
        // direction: withheld_by_us (kita pemotong, saat bayar pemasok) | withheld_from_us (dipotong pelanggan).
        Schema::create('withholding_slips', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('branch_id', 'branches');
            $table->string('direction', 20);
            $table->ref('tax_code_id', 'tax_codes', false);
            $table->string('tax_object_code', 20)->nullable();
            $table->string('number', 40)->nullable()->comment('Nomor bukti potong');
            $table->date('date');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->string('source_type', 60);
            $table->unsignedBigInteger('source_id');
            $table->string('partner_type', 20);
            $table->unsignedBigInteger('partner_id');
            $table->string('counterparty_id_type', 10);
            $table->text('counterparty_tax_id')->nullable();
            $table->string('counterparty_nitku', 22)->nullable();
            $table->string('counterparty_name', 150);
            $table->string('reference_document', 60)->nullable()->comment('Dokumen dasar (no faktur)');
            $table->money('base_amount')->comment('DPP');
            $table->decimal('rate', 9, 6);
            $table->money('tax_amount');
            $table->string('status', 15)->default('draft')->comment('draft | exported | approved | cancelled');
            $table->ref('coretax_export_id', 'coretax_exports', true, 'null');
            $table->timestamps();
            $table->index(['company_id', 'direction', 'period_year', 'period_month'], 'withholding_period_idx');
            $table->index(['source_type', 'source_id']);
        });

        // Penyetoran pajak (PPh 25, PPh final UMKM, PPN kurang bayar) untuk rekap & ekualisasi.
        Schema::create('tax_payments', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('tax_type', 20)->comment('ppn, pph21, pph23, pph4_2, pph25, pph29, pph_final_umkm');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->string('billing_code', 30)->nullable()->comment('Kode billing');
            $table->string('ntpn', 30)->nullable();
            $table->date('paid_date')->nullable();
            $table->money('amount');
            $table->ref('cash_payment_id', 'cash_payments', true, 'null');
            $table->timestamps();
            $table->index(['company_id', 'tax_type', 'period_year', 'period_month'], 'tax_payments_period_idx');
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            foreach (['tax_payments', 'withholding_slips', 'tax_invoices', 'coretax_exports'] as $t) {
                Schema::dropIfExists($t);
            }
        });
    }
};
