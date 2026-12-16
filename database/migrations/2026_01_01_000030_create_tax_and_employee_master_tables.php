<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master pajak (FR-CO-06, FR-TX-01..03) dan karyawan/komponen gaji (FR-CO-09/10).
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
         * Kode pajak. type: ppn, ppnbm, pph21, pph22, pph23, pph4_2, pph15, pph_final_umkm.
         * Tarif yang berlaku per periode ada di tax_rates (PPN 11% -> 12%).
         */
        Schema::create('tax_codes', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('type', 20);
            $table->decimal('rate', 9, 6)->default(0)->comment('Tarif default (%); lihat tax_rates untuk per periode');
            $table->boolean('is_withholding')->default(false)->comment('PPh dipotong/dipungut');
            $table->boolean('use_dpp_other')->default(false)->comment('DPP nilai lain 11/12');
            $table->string('tax_object_code', 20)->nullable()->comment('Kode Objek Pajak e-Bupot, mis. 24-104-01');
            $table->ref('sales_account_id', 'accounts')->comment('PPN Keluaran / PPh dibayar di muka');
            $table->ref('purchase_account_id', 'accounts')->comment('PPN Masukan / Utang PPh');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('tax_code_id', 'tax_codes', false, 'cascade');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->decimal('rate', 9, 6);
            $table->unsignedSmallInteger('dpp_numerator')->default(1)->comment('DPP nilai lain, mis. 11');
            $table->unsignedSmallInteger('dpp_denominator')->default(1)->comment('mis. 12');
            $table->timestamps();
            $table->index(['tax_code_id', 'effective_from']);
        });

        Schema::table('expense_entry_lines', function (Blueprint $table) {
            $table->foreign('tax_code_id')->references('id')->on('tax_codes')->nullOnDelete();
        });

        // Kode transaksi faktur Coretax 01..10 (FR-TX-03). Global.
        Schema::create('tax_transaction_codes', function (Blueprint $table) {
            $table->char('code', 2)->primary();
            $table->string('name');
            $table->string('direction', 10)->default('both')->comment('output | input | both');
            $table->boolean('uses_dpp_other')->default(false);
        });

        // Rentang NSFP (FR-TX-02). Coretax umumnya memberi NSFP saat upload; tabel ini tetap untuk alokasi lokal bila dipakai.
        Schema::create('tax_invoice_ranges', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->unsignedSmallInteger('year');
            $table->string('prefix', 10)->nullable();
            $table->unsignedBigInteger('start_number');
            $table->unsignedBigInteger('end_number');
            $table->unsignedBigInteger('next_number');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Karyawan (FR-CO-09). Dirancang agar add-on payroll bisa memakai tabel yang sama.
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('branch_id', 'branches');
            $table->ref('department_id', 'departments');
            $table->ref('user_id', 'users', true, 'null');
            $table->string('code', 30)->comment('ID Karyawan');
            $table->string('salutation', 10)->nullable();
            $table->string('name', 150);
            $table->text('nik')->nullable()->comment('No KTP, terenkripsi');
            $table->text('npwp')->nullable()->comment('Terenkripsi');
            $table->string('position', 100)->nullable();
            $table->date('join_date')->nullable();
            $table->date('resign_date')->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('nationality', 3)->default('IDN');
            $table->boolean('is_salesperson')->default(false);
            $table->boolean('is_pph21_subject')->default(true);
            $table->string('employment_status', 30)->nullable()->comment('tetap, tidak_tetap, bukan_pegawai_*, komisaris');
            $table->boolean('uses_ptkp')->default(true);
            $table->string('ptkp_status', 5)->nullable()->comment('TK/0 .. K/3');
            $table->string('ter_category', 2)->nullable()->comment('A, B, C (PPh 21 TER)');
            $table->unsignedTinyInteger('pph_start_month')->nullable();
            $table->money('prior_income');
            $table->money('prior_pph21');
            $table->string('bank_name', 60)->nullable();
            $table->text('bank_account_number')->nullable()->comment('Terenkripsi');
            $table->string('bank_account_holder', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        // Komponen gaji/tunjangan/potongan (FR-CO-10).
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('type', 15)->comment('earning | deduction | employer_contribution');
            $table->boolean('is_taxable')->default(true);
            $table->string('bpjs_type', 20)->nullable()->comment('kesehatan, jht, jp, jkk, jkm');
            $table->ref('expense_account_id', 'accounts');
            $table->ref('liability_account_id', 'accounts');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        // Nilai tetap komponen per karyawan.
        Schema::create('employee_salary_components', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('employee_id', 'employees', false, 'cascade');
            $table->ref('salary_component_id', 'salary_components', false, 'cascade');
            $table->money('amount');
            $table->timestamps();
            $table->unique(['employee_id', 'salary_component_id'], 'emp_salary_comp_uq');
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            Schema::table('expense_entry_lines', fn (Blueprint $t) => $t->dropForeign(['tax_code_id']));
            foreach (['employee_salary_components', 'salary_components', 'employees', 'tax_invoice_ranges',
                'tax_transaction_codes', 'tax_rates', 'tax_codes'] as $t) {
                Schema::dropIfExists($t);
            }
        });
    }
};
