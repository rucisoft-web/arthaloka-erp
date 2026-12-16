<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Persediaan - master dan buku stok (FR-IN-01..06, 12, 14, 15; SRS 5.3 InventoryService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('code', 20);
            $table->string('name', 50);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('item_categories', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('parent_id', 'item_categories');
            $table->string('code', 30)->nullable();
            $table->string('name', 100);
            $table->json('default_accounts')->nullable()->comment('Akun default untuk barang baru di kategori ini');
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('branch_id', 'branches');
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('description')->nullable();
            $table->text('address')->nullable();
            $table->string('person_in_charge', 100)->nullable();
            $table->boolean('is_damaged_goods')->default(false)->comment('Gudang Barang Rusak');
            $table->boolean('is_consignment')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        // Barang & Jasa (FR-IN-01). type: inventory, non_inventory, service, group, production_cost
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->string('code', 50);
            $table->string('barcode', 50)->nullable()->comment('UPC/Barcode');
            $table->string('name', 200);
            $table->string('type', 20)->default('inventory');
            $table->ref('category_id', 'item_categories');
            $table->ref('brand_id', 'brands');
            $table->ref('base_unit_id', 'units', false);
            $table->ref('sales_unit_id', 'units')->comment('Default Satuan Jual');
            $table->ref('purchase_unit_id', 'units')->comment('Satuan Beli');
            $table->string('tracking', 10)->default('none')->comment('none | serial | batch (FR-IN-06)');
            $table->decimal('waste_percent', 7, 4)->default(0);
            // Harga
            $table->money('sales_price')->comment('Harga Jual Satuan #1');
            $table->qty('min_sales_qty');
            $table->money('purchase_price');
            $table->qty('min_purchase_qty');
            $table->unsignedBigInteger('main_vendor_id')->nullable()->comment('FK ditambahkan di migrasi pembelian');
            // Stok
            $table->decimal('min_stock', 19, 6)->nullable();
            $table->decimal('max_stock', 19, 6)->nullable();
            // Pajak default
            $table->ref('sales_tax_code_id', 'tax_codes');
            $table->ref('purchase_tax_code_id', 'tax_codes');
            $table->ref('pph_tax_code_id', 'tax_codes')->comment('PPh untuk jasa (mis. PPh 23)');
            // Akun (prioritas pertama di 3.15, lalu mitra, lalu account_mappings)
            $table->ref('inventory_account_id', 'accounts');
            $table->ref('sales_account_id', 'accounts');
            $table->ref('sales_return_account_id', 'accounts');
            $table->ref('sales_discount_account_id', 'accounts');
            $table->ref('delivered_goods_account_id', 'accounts')->comment('Barang terkirim belum ditagih');
            $table->ref('cogs_account_id', 'accounts');
            $table->ref('purchase_return_account_id', 'accounts');
            $table->ref('unbilled_purchase_account_id', 'accounts')->comment('Barang diterima belum ditagih');
            $table->ref('expense_account_id', 'accounts')->comment('Untuk non persediaan/jasa yang dibeli');
            // Lain-lain
            $table->decimal('weight', 12, 4)->nullable();
            $table->string('dimensions', 50)->nullable();
            $table->string('image_path')->nullable();
            $table->text('notes')->nullable();
            $table->json('custom_attributes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'barcode']);
            $table->index(['company_id', 'name']);
        });

        // Satuan bertingkat hingga 5 per barang (FR-IN-02).
        Schema::create('item_units', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('item_id', 'items', false, 'cascade');
            $table->ref('unit_id', 'units', false);
            $table->decimal('ratio', 19, 6)->comment('1 satuan ini = ratio x satuan dasar');
            $table->money('sales_price');
            $table->string('barcode', 50)->nullable();
            $table->timestamps();
            $table->unique(['item_id', 'unit_id']);
        });

        // Komponen barang grup/bundling.
        Schema::create('item_bundle_components', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('item_id', 'items', false, 'cascade');
            $table->ref('component_item_id', 'items', false);
            $table->ref('unit_id', 'units', false);
            $table->qty('qty');
            $table->timestamps();
        });

        // Saldo stok terkini per gudang (FR-IN-12). Dikunci FOR UPDATE saat posting (NFR-04).
        Schema::create('item_warehouse_balances', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('item_id', 'items', false, 'cascade');
            $table->ref('warehouse_id', 'warehouses', false, 'cascade');
            $table->qty('qty_on_hand');
            $table->qty('qty_ordered')->comment('Dipesan pelanggan belum terkirim');
            $table->qty('qty_on_order')->comment('PO belum diterima');
            $table->qty('qty_in_transit');
            $table->money('value')->comment('Nilai persediaan');
            $table->decimal('avg_cost', 19, 4)->default(0);
            $table->timestamps();
            $table->unique(['item_id', 'warehouse_id']);
        });

        // Lapisan biaya FIFO (FR-IN-05). Dipakai hanya bila companies.inventory_cost_method = fifo.
        Schema::create('cost_layers', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('item_id', 'items', false, 'cascade');
            $table->ref('warehouse_id', 'warehouses', false, 'cascade');
            $table->date('date');
            $table->unsignedBigInteger('stock_movement_id')->comment('Gerakan masuk asal lapisan');
            $table->decimal('qty_in', 19, 6);
            $table->qty('qty_remaining');
            $table->decimal('unit_cost', 19, 4);
            $table->timestamps();
            $table->index(['company_id', 'item_id', 'warehouse_id', 'date'], 'cost_layers_fifo_idx');
        });

        // Kartu stok (FR-IN-14). qty bertanda: + masuk, - keluar, dalam satuan dasar.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('item_id', 'items', false);
            $table->ref('warehouse_id', 'warehouses', false);
            $table->date('date');
            $table->unsignedBigInteger('sequence')->default(0)->comment('Urutan dalam tanggal yang sama');
            $table->string('source_type', 60);
            $table->unsignedBigInteger('source_id');
            $table->string('source_number', 40)->nullable();
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->decimal('qty', 19, 6);
            $table->decimal('unit_cost', 19, 4)->default(0);
            $table->money('total_cost');
            $table->qty('running_qty');
            $table->money('running_value');
            $table->string('serial_or_batch', 80)->nullable();
            $table->date('expiry_date')->nullable();
            $table->boolean('cost_is_final')->default(true)->comment('false = menunggu RecalculateCost');
            $table->timestamps();
            $table->index(['company_id', 'item_id', 'warehouse_id', 'date', 'sequence'], 'stock_mov_card_idx');
            $table->index(['source_type', 'source_id']);
        });

        // Nomor seri / batch & kedaluwarsa (FR-IN-06).
        Schema::create('item_batches', function (Blueprint $table) {
            $table->id();
            $table->companyId();
            $table->ref('item_id', 'items', false, 'cascade');
            $table->ref('warehouse_id', 'warehouses', false, 'cascade');
            $table->string('number', 80);
            $table->string('kind', 10)->default('batch')->comment('serial | batch');
            $table->date('expiry_date')->nullable();
            $table->qty('qty_on_hand');
            $table->timestamps();
            $table->unique(['item_id', 'warehouse_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            foreach (['item_batches', 'stock_movements', 'cost_layers', 'item_warehouse_balances', 'item_bundle_components',
                'item_units', 'items', 'warehouses', 'brands', 'item_categories', 'units'] as $t) {
                Schema::dropIfExists($t);
            }
        });
    }
};
