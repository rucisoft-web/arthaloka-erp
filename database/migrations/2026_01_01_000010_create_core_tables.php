<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Core: Data Usaha, cabang, dimensi, mata uang, penomoran, pengaturan.
 * SRS 3.0 (FR-G), 3.1 (FR-CO, FR-ST), 5.4 kelompok Core.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Mata uang global (ISO 4217); kurs disimpan per Data Usaha.
        Schema::create('currencies', function (Blueprint $table) {
            $table->char('code', 3)->primary();
            $table->string('name', 60);
            $table->string('symbol', 10)->nullable();
            $table->unsignedTinyInteger('decimals')->default(2);
            $table->timestamps();
        });

        // Data Usaha (tenant). FR-CO-01, tab Preferensi Perusahaan & Pajak.
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('business_category', 50)->nullable()->comment('dagang, jasa, manufaktur, kontraktor');
            $table->string('business_field', 100)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('fax', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('logo_path')->nullable();
            // Pajak
            $table->string('tax_name', 150)->nullable()->comment('Nama untuk pajak');
            $table->text('npwp')->nullable()->comment('Terenkripsi (NFR-05)');
            $table->string('nitku', 22)->nullable();
            $table->string('klu', 10)->nullable();
            $table->boolean('is_pkp')->default(false);
            $table->string('pkp_number', 50)->nullable();
            $table->date('pkp_date')->nullable();
            $table->string('tax_business_type', 50)->nullable();
            $table->string('income_tax_scheme', 20)->default('general')->comment('general | final_umkm (PP 55/2022 0,5%)');
            // Akuntansi
            $table->string('accounting_standard', 20)->default('SAK_EMKM')->comment('SAK_EMKM | SAK_EP | SAK');
            $table->char('base_currency', 3)->default('IDR');
            $table->foreign('base_currency')->references('code')->on('currencies');
            $table->date('start_date')->comment('Tanggal mulai data');
            $table->unsignedTinyInteger('fiscal_year_start_month')->default(1);
            $table->date('lock_date')->nullable()->comment('Tanggal Kunci FR-ST-05');
            $table->string('inventory_cost_method', 10)->default('average')->comment('average | fifo (FR-IN-05)');
            $table->boolean('allow_negative_stock')->default(false);
            $table->string('timezone', 40)->default('Asia/Jakarta');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('code', 20);
            $table->string('name', 100);
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('nitku', 22)->nullable()->comment('NITKU cabang untuk Coretax');
            $table->boolean('is_head_office')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('parent_id', 'departments');
            $table->string('code', 20);
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        // Proyek sebagai dimensi biaya (FR-CO-04). Modul Proyek Kontraktor menambah tabel sendiri nanti.
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('code', 20);
            $table->string('name', 150);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        // Keanggotaan pengguna per Data Usaha.
        Schema::create('company_user', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('user_id', 'users', false, 'cascade');
            $table->boolean('is_active')->default(true);
            $table->boolean('own_transactions_only')->default(false)->comment('Hanya transaksi milik sendiri');
            $table->boolean('hide_cost')->default(false)->comment('Sembunyikan harga beli & HPP');
            $table->string('access_restriction', 20)->default('none')->comment('none | all | schedule (FR-ST-10)');
            $table->json('access_schedule')->nullable()->comment('Hari & jam akses bila schedule');
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
        });

        // Pembatasan per pengguna: cabang, gudang, akun kas/bank (FR-ST-02).
        Schema::create('user_access_scopes', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('user_id', 'users', false, 'cascade');
            $table->string('scope_type', 20)->comment('branch | warehouse | bank_account');
            $table->unsignedBigInteger('scope_id');
            $table->timestamps();
            $table->unique(['company_id', 'user_id', 'scope_type', 'scope_id'], 'user_access_scopes_uq');
        });

        // Preferensi per Data Usaha (FR-ST-01, 12 tab) sebagai key-value bertipe JSON.
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('group', 40)->comment('features, sales, purchase, approval, attachments, misc ...');
            $table->string('key', 80);
            $table->json('value')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'group', 'key']);
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->currency();
            $table->date('date');
            $table->decimal('rate', 19, 6);
            $table->decimal('tax_rate', 19, 6)->nullable()->comment('Kurs pajak (KMK)');
            $table->timestamps();
            $table->unique(['company_id', 'currency_code', 'date']);
        });

        // Pola penomoran per jenis dokumen dan cabang (FR-G-01, FR-ST-03).
        Schema::create('number_formats', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('branch_id', 'branches', true, 'cascade');
            $table->string('document_type', 60)->comment('mis. sales_invoice, cash_voucher');
            $table->string('scope_type', 30)->nullable()->comment('Mis. bank_account untuk Nomor Bukti Kas/Bank per akun');
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('name', 60)->nullable();
            $table->string('pattern', 80)->comment('mis. SI/{BRANCH}/{YYYY}/{MM}/{SEQ:5}');
            $table->string('reset_period', 10)->default('yearly')->comment('never | yearly | monthly');
            $table->boolean('allow_manual')->default(false);
            $table->boolean('is_default')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'document_type', 'branch_id'], 'number_formats_lookup_idx');
        });

        // Counter; diambil dengan SELECT ... FOR UPDATE (SRS 5.3 NumberingService).
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('number_format_id', 'number_formats', false, 'cascade');
            $table->string('period_key', 10)->default('-')->comment('YYYY, YYYYMM, atau -');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['number_format_id', 'period_key']);
        });

        // Syarat pembayaran "2/10, n/30" (FR-CO-07).
        Schema::create('payment_terms', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('code', 20);
            $table->string('name', 60);
            $table->unsignedSmallInteger('due_days')->default(0);
            $table->unsignedSmallInteger('discount_days')->default(0);
            $table->decimal('discount_percent', 7, 4)->default(0);
            $table->boolean('is_cod')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('name', 60);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('fob_terms', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('name', 60);
            $table->string('responsibility', 20)->default('shipping_point')->comment('shipping_point | destination');
            $table->timestamps();
        });

        // Lampiran berkas untuk dokumen/master apa pun (FR-G-02, FR-ST-11).
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->morphs('attachable');
            $table->string('disk', 20)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->ref('uploaded_by', 'users', true, 'null');
            $table->timestamps();
        });

        // Log aktivitas tak dapat diubah (FR-G-11, FR-CO-15, NFR-07, SRS 6.2).
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable()->comment('Null untuk event instalasi, mis. login');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('event', 30)->comment('created, updated, deleted, voided, approved, posted, printed, exported, login, login_failed, permission_changed, lock_date_changed');
            $table->string('module', 40)->nullable();
            $table->nullableMorphs('auditable');
            $table->string('document_number', 40)->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'created_at']);
            $table->index(['company_id', 'user_id', 'created_at']);
            $table->index(['company_id', 'module', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            foreach (['audit_logs', 'attachments', 'fob_terms', 'shipping_methods', 'payment_terms', 'number_sequences',
                'number_formats', 'exchange_rates', 'settings', 'user_access_scopes', 'company_user', 'projects',
                'departments', 'branches', 'companies', 'currencies'] as $t) {
                Schema::dropIfExists($t);
            }
        });
    }
};
