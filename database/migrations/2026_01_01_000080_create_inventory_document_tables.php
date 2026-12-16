<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dokumen persediaan: Pemindahan Barang (FR-IN-07), Penyesuaian Persediaan (FR-IN-08),
 * Perintah & Hasil Stok Opname (FR-IN-09/10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_transfers', function (Blueprint $table) {
            $table->documentHeader(posts: false, multiCurrency: false);
            $table->string('process', 10)->default('direct')->comment('direct | send | receive (dengan status dalam perjalanan)');
            $table->ref('from_warehouse_id', 'warehouses', false);
            $table->ref('to_warehouse_id', 'warehouses', false);
            $table->ref('send_transfer_id', 'item_transfers', true, 'null')->comment('Untuk dokumen terima: pasangan dokumen kirim');
            $table->string('shipment_status', 15)->nullable()->comment('in_transit | partial | received');
        });

        Schema::create('item_transfer_lines', function (Blueprint $table) {
            $table->documentLine('item_transfers', 'item_transfer_id', false);
            $table->ref('send_line_id', 'item_transfer_lines', true, 'null');
            $table->string('serial_or_batch', 80)->nullable();
            $table->decimal('unit_cost', 19, 4)->default(0);
            $table->qty('qty_received')->comment('Cache untuk dokumen kirim');
        });

        Schema::create('inventory_adjustments', function (Blueprint $table) {
            $table->documentHeader(multiCurrency: false);
            $table->ref('adjustment_account_id', 'accounts', false)->comment('Default Beban Selisih Stok');
            $table->string('source_type', 60)->nullable()->comment('stocktake_order bila dari opname');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->boolean('is_opening_balance')->default(false)->comment('Saldo awal stok');
        });

        Schema::create('inventory_adjustment_lines', function (Blueprint $table) {
            $table->documentLine('inventory_adjustments', 'inventory_adjustment_id');
            $table->string('adjustment_type', 3)->default('in')->comment('in | out');
            $table->decimal('unit_cost', 19, 4)->default(0)->comment('Wajib untuk penambahan');
            $table->money('total_cost');
            $table->string('serial_or_batch', 80)->nullable();
            $table->date('expiry_date')->nullable();
        });

        // Perintah Stok Opname: lembar hitung & pembekuan stok sistem.
        Schema::create('stocktake_orders', function (Blueprint $table) {
            $table->documentHeader(posts: false, multiCurrency: false);
            $table->ref('warehouse_id', 'warehouses', false);
            $table->date('start_date')->nullable();
            $table->string('person_in_charge', 100)->nullable();
            $table->string('counted_by', 100)->nullable();
            $table->json('filters')->nullable()->comment('Kategori, pemasok, merek, barang');
            $table->timestamp('snapshot_at')->nullable()->comment('Waktu stok sistem dibekukan');
            $table->ref('inventory_adjustment_id', 'inventory_adjustments', true, 'null');
        });

        Schema::create('stocktake_order_lines', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('stocktake_order_id', 'stocktake_orders', false, 'cascade');
            $table->ref('item_id', 'items', false);
            $table->ref('unit_id', 'units', false);
            $table->string('serial_or_batch', 80)->nullable();
            $table->qty('system_qty');
            $table->decimal('counted_qty', 19, 6)->nullable();
            $table->decimal('unit_cost', 19, 4)->default(0);
            $table->unique(['stocktake_order_id', 'item_id', 'serial_or_batch'], 'stocktake_order_item_uq');
        });

        Schema::create('stocktake_results', function (Blueprint $table) {
            $table->documentHeader(posts: false, multiCurrency: false);
            $table->ref('stocktake_order_id', 'stocktake_orders', false, 'cascade');
        });

        Schema::create('stocktake_result_lines', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('stocktake_result_id', 'stocktake_results', false, 'cascade');
            $table->ref('item_id', 'items', false);
            $table->ref('unit_id', 'units', false);
            $table->qty('qty');
            $table->decimal('unit_ratio', 19, 6)->default(1);
            $table->qty('qty_base');
            $table->string('serial_or_batch', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            foreach (['stocktake_result_lines', 'stocktake_results', 'stocktake_order_lines', 'stocktake_orders',
                'inventory_adjustment_lines', 'inventory_adjustments', 'item_transfer_lines', 'item_transfers'] as $t) {
                Schema::dropIfExists($t);
            }
        });
    }
};
