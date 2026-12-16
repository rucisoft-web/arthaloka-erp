# Desain basis data Arthaloka ERP (rilis 1)

Acuan: SRS (nama kerja awal: SIAKU), peta proses bisnis SPKN, dan Spesifikasi form, proses, dan laporan. Diagram ada di [ERD.md](ERD.md) dan `docs/erd/svg/`.

## Cakupan

| Modul | Migrasi | Tabel utama |
|---|---|---|
| Core | `000010`, `000030` | companies, branches, departments, projects, company_user, user_access_scopes, settings, exchange_rates, number_formats, number_sequences, payment_terms, shipping_methods, fob_terms, attachments, audit_logs |
| Buku Besar | `000020` | accounts, account_mappings, fiscal_years, fiscal_periods, journal_entries, journal_lines, opening_balances, journal_vouchers(+lines), expense_entries(+lines), recurring_transactions |
| Pajak | `000030`, `000085` | tax_codes, tax_rates, tax_transaction_codes, tax_invoice_ranges, tax_invoices, withholding_slips, coretax_exports, tax_payments |
| Karyawan & gaji | `000030`, `000086` | employees, salary_components, employee_salary_components, salary_records, salary_record_employees, salary_record_lines |
| Persediaan | `000040`, `000080` | units, item_categories, brands, warehouses, items, item_units, item_bundle_components, item_warehouse_balances, cost_layers, stock_movements, item_batches, item_transfers(+lines), inventory_adjustments(+lines), stocktake_orders(+lines), stocktake_results(+lines) |
| Kas & Bank | `000050` | bank_accounts, cash_receipts(+lines), cash_payments(+lines), bank_transfers(+charges), bank_statements(+lines), bank_reconciliations(+items) |
| Penjualan | `000060` | customer_categories, price_levels, customers, partner_addresses, partner_contacts, item_prices, sales_quotations, sales_orders, sales_deliveries, sales_down_payments, sales_invoices, sales_invoice_down_payments, sales_receipts, sales_receipt_allocations, sales_returns (+lines tiap dokumen) |
| Pembelian | `000070` | vendor_categories, vendors, vendor_bank_accounts, vendor_branch, vendor_prices, purchase_requests, purchase_orders, goods_receipts, purchase_down_payments, purchase_invoices, purchase_invoice_down_payments, purchase_payments, purchase_payment_allocations, purchase_returns (+lines tiap dokumen) |
| Sistem | `000088`, `000090` | document_charges, document_comments, approval_rules, approval_rule_steps, approval_requests, approval_actions, report_definitions, saved_reports, notifications, roles/permissions (spatie, per Data Usaha) |

Di luar rilis 1 (tabel belum dibuat): Manufaktur, Aset Tetap, Proyek Kontraktor, Anggaran, integrasi e-Commerce/e-Payment/POS, payroll lengkap. Kolom `project_id`, `department_id`, akun WIP dan selisih produksi sudah disiapkan agar modul tersebut bisa ditambah tanpa mengubah tabel yang ada.

## Konvensi

- **Isolasi Data Usaha (NFR-06):** setiap tabel bisnis punya `company_id` (FK cascade ke `companies`). Model memakai trait `BelongsToCompany` yang menambah global scope dan mengisi `company_id` otomatis dari `CurrentCompany`.
- **Uang dan kuantitas:** `DECIMAL(19,4)` untuk nilai, `DECIMAL(19,6)` untuk kuantitas dan kurs. Model meng-cast ke string desimal; perhitungan memakai BCMath (`App\Support\Money`), tidak pernah float.
- **Header dokumen** dibuat dengan makro `documentHeader()` (`app/Support/Database/SchemaMacros.php`): cabang, departemen, proyek, seri penomoran, nomor unik per Data Usaha, tanggal, status, mata uang + kurs, `journal_entry_id`, `posted_at`, approval, pembatalan, pembuat/pengubah, atribut tambahan JSON.
- **Baris dokumen** dibuat dengan `documentLine()` + `pricing()`: barang, nama barang, satuan, kuantitas, rasio satuan, `qty_base`, gudang, dimensi, harga, diskon bertingkat (`"10+5"`), PPN/PPnBM, DPP, total baris.
- **Status** (FR-G-03) disimpan sebagai varchar: `draft, pending_approval, approved, partial, completed, closed, void` (`App\Enums\DocumentStatus`). Label Accurate per dokumen (mis. "Belum lunas", "Terproses") dipetakan di UI.
- **Relasi Ambil (FR-G-04)** disimpan sebagai FK eksplisit di tabel baris (`sales_order_line_id`, `sales_delivery_line_id`, `purchase_order_line_id`, `goods_receipt_line_id`, ...). Baris sumber menyimpan cache `qty_delivered/qty_invoiced/qty_received/qty_returned` yang dihitung ulang oleh DocumentStatusService. FK eksplisit dipilih daripada `source_type/source_line_id` generik supaya MySQL menjaga integritas dan dokumen yang sudah diambil tidak bisa dihapus.
- **Morph alias** pendek (`sales_invoice`, `customer`, ...) dipakai di semua kolom `*_type`; daftar ada di `config/morph_map.php`.
- **Kolom sensitif** (NPWP, NIK, nomor rekening, kredensial API bank) bertipe `TEXT` dan di-cast `encrypted` (NFR-05). Konsekuensinya kolom ini tidak bisa dicari langsung; pencarian NPWP memakai `nitku` atau nama.
- **Nama constraint** dipendekkan otomatis bila melewati 64 karakter (batas MySQL).

## Buku besar dan posting

- `PostingService` (`app/Services/Posting`) adalah satu-satunya jalur menulis `journal_entries`/`journal_lines`. Dokumen mengimplementasikan `Postable::buildJournal()`; contoh sudah ada pada `JournalVoucher` dan `CashPayment`.
- Penjaga: debit = kredit, akun induk/nonaktif ditolak, Tanggal Kunci (`companies.lock_date`, bisa dilewati dengan izin `posting.bypass-lock-date`), periode tertutup (`fiscal_periods.status`).
- **Edit dokumen yang sudah diposting** di periode terbuka: jurnal lama diganti dalam satu transaksi dengan nomor jurnal yang sama, dan isi lamanya dicatat di `audit_logs` (SRS 5.3).
- **Pembatalan dokumen:** membuat jurnal balik (`is_reversal`, `reversed_entry_id`); jurnal asli tidak dihapus (SRS 2.5). Ini menyelesaikan perbedaan antara SRS 2.5 dan 5.3.
- `journal_lines` menyimpan `date`, dimensi, mitra (`partner_type/partner_id`) dan sumber baris agar Neraca, Laba Rugi, buku besar pembantu piutang/utang, dan drill-down bisa dibaca dari satu tabel (NFR-01).
- Akun default per fitur ada di `account_mappings` (key = `system_key` akun di templat COA). Urutan prioritas akun: barang → pelanggan/pemasok → `account_mappings` (SRS 3.15).

## SAK EMKM

- `companies.accounting_standard` default `SAK_EMKM`. Templat COA (`database/data/coa_sak_emkm.php`) mengikuti pos Laporan Posisi Keuangan dan Laba Rugi SAK EMKM lewat kolom `accounts.report_group` (kas_setara_kas, piutang_usaha, persediaan, aset_tetap, utang_usaha, utang_bank, modal, saldo_laba, pendapatan, beban_pokok, beban, beban_keuangan, beban_pajak_penghasilan, ...).
- Pengukuran biaya historis: persediaan rata-rata tertimbang atau FIFO (`companies.inventory_cost_method`), tanpa pajak tangguhan.
- `accounts.cash_flow_category` disiapkan untuk arus kas (PSAK 118) bila klien naik ke SAK EP.

## Perpajakan (fokus pelaporan)

- **PPN:** `tax_codes` + `tax_rates` per periode. PPN 2022-2024 11%; mulai 2025 12% dengan DPP nilai lain 11/12 (`dpp_numerator/dpp_denominator`). Header penjualan/pembelian menyimpan `dpp_amount`, `dpp_other_amount`, `tax_amount`, `luxury_tax_amount`.
- **Faktur pajak:** setiap faktur penjualan, uang muka, dan retur yang dikenai PPN menghasilkan baris `tax_invoices` (output); faktur pembelian menghasilkan `tax_invoices` (input) dengan `is_creditable` dan masa kredit. Data lawan transaksi (NPWP/NIK/paspor, NITKU, nama, alamat) disalin saat transaksi agar XML Coretax tidak berubah bila master berubah.
- **Kode transaksi Coretax** 01-10 ada di `tax_transaction_codes`; pelanggan dan faktur menyimpan kode dan tipe transaksi (faktur pajak, dokumen tertentu, ekspor, digunggung).
- **PPh:** `withholding_slips` mencatat bukti potong yang kita buat (PPh 23/4(2)/21 saat membayar) dan yang kita terima (PPh 23 dipotong pelanggan saat pelunasan). `coretax_exports` mencatat setiap berkas XML e-Faktur/e-Bupot dan impor balik NSFP/status.
- **PPh final UMKM 0,5%** (PP 55/2022) tersedia sebagai kode pajak dan `companies.income_tax_scheme = final_umkm`. `tax_payments` mencatat setoran (kode billing, NTPN) untuk rekap dan ekualisasi.
- Kode Objek Pajak e-Bupot sengaja kosong di seeder; isi dari daftar KOP Coretax yang berlaku.

## Kas & Bank: BCA dan BJB

- `bank_accounts.bank_code` + `integration_driver` membuat konektor generik. Rilis 1: `bca_api` dan `bca_klikbisnis_csv`. Bila Bank BJB diputuskan masuk, cukup tambah driver (mis. `bjb_csv`) tanpa migrasi baru.
- `bank_statement_lines.external_id` (hash) mencegah impor mutasi ganda; `bank_reconciliation_items.journal_line_id` unik sehingga satu baris jurnal hanya direkonsiliasi sekali.
- Kas kecil SPKN: `cash_payment_lines.petty_voucher_number` menyimpan nomor bon per baris, `bank_accounts.petty_cash_limit` untuk plafon, dan `cash_payments.is_petty_cash_replenishment` untuk rekap penggantian.

## Celah proses SPKN yang sudah ditampung skema

| Temuan | Di skema |
|---|---|
| Faktur pembelian 100, penerimaan barang 40 | `purchase_invoices.invoice_kind` (goods/expense) membedakan faktur jasa/biaya |
| Sewa dibayar di muka dan PPh 25 lewat jurnal manual bulanan | `recurring_transactions` + akun `prepaid_rent`, `prepaid_pph25` |
| Stok opname lewat Penyesuaian Persediaan | `stocktake_orders/results` menghasilkan `inventory_adjustments` (`source_type = stocktake_order`) |
| Kas kecil sebagai rekap nomor bon | nomor bon per baris pembayaran |
| Gaji di luar sistem, BPJS lewat jurnal | `salary_records` + komponen BPJS di `salary_components` |

## Menjalankan

```sh
cp .env.example .env && php artisan key:generate
# atur DB_* untuk MySQL 8 (utf8mb4)
php artisan migrate --seed      # data referensi + Data Usaha contoh "PT Contoh Usaha"
php artisan test                # butuh database arthaloka_test
```
