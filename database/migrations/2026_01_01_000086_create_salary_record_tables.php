<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pencatatan Gaji sederhana (FR-GL-06). Payroll lengkap (BPJS, PPh 21 TER, slip gaji) adalah add-on;
 * tabel ini cukup untuk jurnal Beban Gaji vs Utang Gaji/Utang PPh 21/Utang BPJS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_records', function (Blueprint $table) {
            $table->documentHeader(multiCurrency: false);
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->ref('salary_payable_account_id', 'accounts', false)->comment('Utang Gaji');
            $table->ref('pph21_payable_account_id', 'accounts')->comment('Utang PPh 21');
            $table->money('total_earnings');
            $table->money('total_deductions');
            $table->money('total_pph21');
            $table->money('net_pay');
            $table->money('paid_amount');
        });

        Schema::create('salary_record_employees', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('salary_record_id', 'salary_records', false, 'cascade');
            $table->ref('employee_id', 'employees', false);
            $table->ref('department_id', 'departments');
            $table->ref('project_id', 'projects');
            $table->money('earnings');
            $table->money('deductions');
            $table->string('pph21_method', 10)->default('manual')->comment('manual | ter');
            $table->decimal('pph21_rate', 9, 6)->nullable();
            $table->money('pph21_amount');
            $table->money('net_pay');
            $table->unique(['salary_record_id', 'employee_id']);
        });

        Schema::create('salary_record_lines', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('salary_record_employee_id', 'salary_record_employees', false, 'cascade');
            $table->ref('salary_component_id', 'salary_components', false);
            $table->money('amount');
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            foreach (['salary_record_lines', 'salary_record_employees', 'salary_records'] as $t) {
                Schema::dropIfExists($t);
            }
        });
    }
};
