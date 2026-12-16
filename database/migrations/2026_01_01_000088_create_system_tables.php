<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel lintas modul: Biaya Lainnya, komentar, persetujuan (FR-AP), laporan tersimpan, notifikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Grid "Biaya Lainnya" pada dokumen penjualan/pembelian; untuk pembelian juga
        // "Biaya Pembelian oleh Pemasok Lain" yang dialokasikan ke HPP (FR-PU-08, FR-PU-16).
        Schema::create('document_charges', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->morphs('chargeable');
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->ref('account_id', 'accounts', false);
            $table->money('amount');
            $table->ref('tax_code_id', 'tax_codes');
            $table->money('tax_amount');
            $table->ref('vendor_id', 'vendors')->comment('Pemasok lain penagih biaya');
            $table->boolean('allocate_to_cost')->default(false)->comment('Alokasikan ke HPP barang');
            $table->string('allocation_method', 10)->nullable()->comment('value | qty');
            $table->string('memo')->nullable();
        });

        Schema::create('document_comments', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->morphs('commentable');
            $table->ref('user_id', 'users', true, 'null');
            $table->text('body');
            $table->timestamps();
        });

        // Persetujuan (FR-AP-01..04, FR-ST-09).
        Schema::create('approval_rules', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('document_type', 60);
            $table->string('name', 100);
            $table->ref('branch_id', 'branches', true, 'cascade');
            $table->decimal('min_amount', 19, 4)->nullable();
            $table->json('conditions')->nullable()->comment('Kondisi tambahan: pelanggan/pemasok, dsb.');
            $table->unsignedSmallInteger('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'document_type', 'is_active'], 'approval_rules_lookup_idx');
        });

        Schema::create('approval_rule_steps', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('approval_rule_id', 'approval_rules', false, 'cascade');
            $table->unsignedTinyInteger('level')->comment('1..5');
            $table->ref('approver_user_id', 'users', true, 'cascade');
            $table->unsignedBigInteger('approver_role_id')->nullable();
            $table->unique(['approval_rule_id', 'level']);
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->morphs('approvable');
            $table->ref('approval_rule_id', 'approval_rules', true, 'null');
            $table->unsignedTinyInteger('current_level')->default(1);
            $table->string('status', 15)->default('pending')->comment('pending | approved | rejected | cancelled');
            $table->ref('requested_by', 'users', true, 'null');
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });

        Schema::create('approval_actions', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('approval_request_id', 'approval_requests', false, 'cascade');
            $table->unsignedTinyInteger('level');
            $table->ref('user_id', 'users', true, 'null');
            $table->string('action', 10)->comment('approve | reject');
            $table->text('notes')->nullable();
            $table->string('channel', 10)->default('web')->comment('web | email');
            $table->timestamp('created_at')->useCurrent();
        });

        // Pustaka laporan dan laporan tersimpan / Memorize (SRS 3.11, spesifikasi form bagian 8).
        Schema::create('report_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('group', 40);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('generator_class');
            $table->json('default_params')->nullable();
            $table->json('available_columns')->nullable();
            $table->string('permission', 80)->nullable();
            $table->timestamps();
        });

        Schema::create('saved_reports', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('user_id', 'users', false, 'cascade');
            $table->string('report_code', 60);
            $table->foreign('report_code')->references('code')->on('report_definitions')->cascadeOnDelete();
            $table->string('name', 150);
            $table->json('params')->nullable();
            $table->json('columns')->nullable();
            $table->boolean('is_favorite')->default(false);
            $table->boolean('is_shared')->default(false);
            $table->string('email_schedule', 20)->nullable()->comment('daily | weekly | monthly');
            $table->timestamps();
        });

        // Notifikasi bawaan Laravel (pengingat jatuh tempo, approval tertunda).
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            foreach (['notifications', 'saved_reports', 'report_definitions', 'approval_actions', 'approval_requests',
                'approval_rule_steps', 'approval_rules', 'document_comments', 'document_charges'] as $t) {
                Schema::dropIfExists($t);
            }
        });
    }
};
