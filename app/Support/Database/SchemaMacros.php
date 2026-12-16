<?php

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint;

/**
 * Makro Blueprint yang dipakai bersama oleh semua migrasi Arthaloka.
 *
 * Konvensi:
 * - Nilai uang DECIMAL(19,4), kuantitas DECIMAL(19,6), kurs DECIMAL(19,6) (SRS 2.5).
 * - Setiap tabel milik Data Usaha punya company_id (isolasi tenant, NFR-06).
 * - Nama constraint dipendekkan otomatis bila melewati batas 64 karakter MySQL.
 */
class SchemaMacros
{
    public static function register(): void
    {
        Blueprint::macro('money', function (string $column) {
            /** @var Blueprint $this */
            return $this->decimal($column, 19, 4)->default(0);
        });

        Blueprint::macro('qty', function (string $column) {
            /** @var Blueprint $this */
            return $this->decimal($column, 19, 6)->default(0);
        });

        Blueprint::macro('rate', function (string $column = 'exchange_rate') {
            /** @var Blueprint $this */
            return $this->decimal($column, 19, 6)->default(1);
        });

        /*
         * Kolom FK dengan nama constraint aman (<= 64 karakter).
         * $onDelete: restrict | cascade | null
         */
        Blueprint::macro('ref', function (string $column, string $on, bool $nullable = true, string $onDelete = 'restrict', string $references = 'id') {
            /** @var Blueprint $this */
            $def = $this->unsignedBigInteger($column);
            if ($nullable) {
                $def->nullable();
            }
            $name = $this->getTable().'_'.$column.'_foreign';
            if (strlen($name) > 64) {
                $name = 'fk_'.substr(md5($name), 0, 10).'_'.substr($column, 0, 40);
            }
            $fk = $this->foreign($column, $name)->references($references)->on($on);
            match ($onDelete) {
                'cascade' => $fk->cascadeOnDelete(),
                'null' => $fk->nullOnDelete(),
                default => $fk->restrictOnDelete(),
            };

            return $def;
        });

        Blueprint::macro('companyId', function () {
            /** @var Blueprint $this */
            return $this->ref('company_id', 'companies', false, 'cascade');
        });

        Blueprint::macro('currency', function (string $column = 'currency_code') {
            /** @var Blueprint $this */
            $this->char($column, 3)->default('IDR');
            $name = $this->getTable().'_'.$column.'_foreign';
            if (strlen($name) > 64) {
                $name = 'fk_'.substr(md5($name), 0, 10).'_'.$column;
            }
            $this->foreign($column, $name)->references('code')->on('currencies')->restrictOnDelete();
        });

        /** Dimensi analisis (FR-CO-04): cabang, departemen, proyek. */
        Blueprint::macro('dimensions', function (bool $withBranch = true) {
            /** @var Blueprint $this */
            if ($withBranch) {
                $this->ref('branch_id', 'branches');
            }
            $this->ref('department_id', 'departments');
            $this->ref('project_id', 'projects');
        });

        /** Pembuat/pengubah (FR-G-02). */
        Blueprint::macro('userstamps', function () {
            /** @var Blueprint $this */
            $this->ref('created_by', 'users', true, 'null');
            $this->ref('updated_by', 'users', true, 'null');
        });

        /**
         * Header dokumen transaksi (FR-G-01..03, FR-G-05).
         * status: draft, pending_approval, approved, partial, completed, closed, void
         */
        Blueprint::macro('documentHeader', function (bool $posts = true, bool $multiCurrency = true) {
            /** @var Blueprint $this */
            $this->id();
            $this->companyId();
            $this->dimensions();
            $this->ref('number_format_id', 'number_formats', true, 'null')->comment('Seri penomoran yang dipilih');
            $this->string('number', 40);
            $this->date('date');
            $this->string('status', 20)->default('draft');
            if ($multiCurrency) {
                $this->currency();
                $this->rate();
            }
            $this->string('reference', 100)->nullable()->comment('No. referensi eksternal');
            $this->text('notes')->nullable();
            $this->json('custom_attributes')->nullable()->comment('Atribut tambahan FR-ST-12');
            if ($posts) {
                $this->ref('journal_entry_id', 'journal_entries', true, 'null');
                $this->timestamp('posted_at')->nullable();
            }
            $this->ref('approved_by', 'users', true, 'null');
            $this->timestamp('approved_at')->nullable();
            $this->ref('voided_by', 'users', true, 'null');
            $this->timestamp('voided_at')->nullable();
            $this->string('void_reason')->nullable();
            $this->userstamps();
            $this->timestamps();

            $t = $this->getTable();
            $this->unique(['company_id', 'number'], substr($t, 0, 40).'_number_uq');
            $this->index(['company_id', 'branch_id', 'date'], substr($t, 0, 40).'_branch_idx');
            $this->index(['company_id', 'date'], substr($t, 0, 40).'_date_idx');
            $this->index(['company_id', 'status'], substr($t, 0, 40).'_status_idx');
        });

        /**
         * Baris dokumen barang/jasa (SRS 5.5). $headerTable = tabel induk.
         */
        Blueprint::macro('documentLine', function (string $headerTable, string $headerColumn, bool $withWarehouse = true) {
            /** @var Blueprint $this */
            $this->id();
            $this->companyId();
            $this->ref($headerColumn, $headerTable, false, 'cascade');
            $this->unsignedSmallInteger('line_no')->default(1);
            $this->ref('item_id', 'items');
            $this->string('item_name')->nullable()->comment('Nama barang, bisa diubah per baris');
            $this->ref('unit_id', 'units');
            $this->qty('qty');
            $this->decimal('unit_ratio', 19, 6)->default(1)->comment('Rasio satuan ke satuan dasar');
            $this->qty('qty_base');
            if ($withWarehouse) {
                $this->ref('warehouse_id', 'warehouses');
            }
            $this->dimensions(false);
            $this->string('notes')->nullable();
        });

        /** Kolom harga, diskon dan pajak per baris. */
        Blueprint::macro('pricing', function () {
            /** @var Blueprint $this */
            $this->money('unit_price');
            $this->string('discount_percent', 30)->nullable()->comment('Diskon bertingkat, mis. "10+5"');
            $this->money('discount_amount');
            $this->ref('tax_code_id', 'tax_codes')->comment('PPN');
            $this->ref('tax2_code_id', 'tax_codes')->comment('PPnBM / pajak kedua');
            $this->money('dpp_amount');
            $this->money('tax_amount');
            $this->money('line_total')->comment('Total harga baris setelah diskon');
        });

        /** Ringkasan nilai di header dokumen penjualan/pembelian. */
        Blueprint::macro('documentTotals', function () {
            /** @var Blueprint $this */
            $this->boolean('tax_inclusive')->default(false);
            $this->money('subtotal');
            $this->string('discount_percent', 30)->nullable();
            $this->money('discount_amount');
            $this->money('dpp_amount')->comment('Dasar Pengenaan Pajak');
            $this->money('dpp_other_amount')->comment('DPP nilai lain 11/12');
            $this->money('tax_amount')->comment('PPN');
            $this->money('luxury_tax_amount')->comment('PPnBM');
            $this->money('charges_amount')->comment('Biaya Lainnya (document_charges)');
            $this->money('total');
            $this->timestamp('printed_at')->nullable();
            $this->timestamp('emailed_at')->nullable();
            $this->string('close_reason')->nullable();
        });
    }
}
