<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data referensi global (bukan per Data Usaha): mata uang dan kode transaksi faktur pajak Coretax.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        DB::table('currencies')->upsert([
            ['code' => 'IDR', 'name' => 'Rupiah', 'symbol' => 'Rp', 'decimals' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimals' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'SGD', 'name' => 'Singapore Dollar', 'symbol' => 'S$', 'decimals' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'CNY', 'name' => 'Yuan Renminbi', 'symbol' => '¥', 'decimals' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'decimals' => 2, 'created_at' => $now, 'updated_at' => $now],
        ], ['code']);

        DB::table('tax_transaction_codes')->upsert([
            ['code' => '01', 'name' => 'Penyerahan kepada pihak yang bukan pemungut PPN', 'direction' => 'both', 'uses_dpp_other' => false],
            ['code' => '02', 'name' => 'Penyerahan kepada pemungut PPN instansi pemerintah', 'direction' => 'both', 'uses_dpp_other' => false],
            ['code' => '03', 'name' => 'Penyerahan kepada pemungut PPN selain instansi pemerintah', 'direction' => 'both', 'uses_dpp_other' => false],
            ['code' => '04', 'name' => 'Penyerahan dengan DPP nilai lain', 'direction' => 'both', 'uses_dpp_other' => true],
            ['code' => '05', 'name' => 'Penyerahan dengan besaran tertentu', 'direction' => 'both', 'uses_dpp_other' => false],
            ['code' => '06', 'name' => 'Penyerahan kepada orang pribadi pemegang paspor luar negeri', 'direction' => 'output', 'uses_dpp_other' => false],
            ['code' => '07', 'name' => 'Penyerahan dengan fasilitas PPN tidak dipungut / ditanggung pemerintah', 'direction' => 'both', 'uses_dpp_other' => false],
            ['code' => '08', 'name' => 'Penyerahan dengan fasilitas dibebaskan dari pengenaan PPN', 'direction' => 'both', 'uses_dpp_other' => false],
            ['code' => '09', 'name' => 'Penyerahan aktiva yang menurut tujuan semula tidak untuk diperjualbelikan', 'direction' => 'both', 'uses_dpp_other' => false],
            ['code' => '10', 'name' => 'Penyerahan lainnya', 'direction' => 'both', 'uses_dpp_other' => true],
        ], ['code']);
    }
}
