# Arthaloka ERP

Aplikasi akuntansi dan ERP on-premise berbasis Laravel + MySQL, setara cakupan Accurate Online untuk UKM Indonesia (SAK EMKM, PPN/PPh, Coretax).

Isi repositori saat ini: skema basis data rilis 1, model Eloquent, layanan inti (posting jurnal, penomoran, setup Data Usaha), dan uji otomatis.

- Desain dan keputusan basis data: [docs/DATABASE.md](docs/DATABASE.md)
- ERD: [docs/ERD.md](docs/ERD.md) (Mermaid) dan `docs/erd/svg/`

## Kebutuhan

PHP 8.3+ (ekstensi bcmath, intl, pdo_mysql), Composer, MySQL 8.0+.

## Mulai

```sh
composer install
cp .env.example .env && php artisan key:generate
# isi DB_DATABASE, DB_USERNAME, DB_PASSWORD
php artisan migrate --seed
php artisan test
```

Login contoh setelah seeding: `admin@arthaloka.local` / `password` (ganti segera).

## Struktur

- `database/migrations/2026_01_01_0000xx_*` migrasi per modul
- `app/Support/Database/SchemaMacros.php` makro kolom dokumen, uang, dimensi
- `app/Models/{Core,Ledger,CashBank,Sales,Purchase,Inventory,Tax,Payroll,System}` model per modul
- `app/Services/Posting` PostingService (satu-satunya jalur menulis jurnal)
- `app/Services/Numbering` NumberingService (nomor dokumen dengan kunci baris)
- `app/Services/Setup` CompanySetupService (COA SAK EMKM, pajak, penomoran, peran)
