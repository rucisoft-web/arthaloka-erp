<?php

namespace App\Services\Setup;

use App\Models\Core\Branch;
use App\Models\Core\Company;
use App\Models\Core\NumberFormat;
use App\Models\Core\PaymentTerm;
use App\Models\Inventory\Unit;
use App\Models\Inventory\Warehouse;
use App\Models\Ledger\Account;
use App\Models\Ledger\AccountMapping;
use App\Models\Ledger\FiscalPeriod;
use App\Models\Ledger\FiscalYear;
use App\Models\Tax\TaxCode;
use App\Models\Tax\TaxRate;
use App\Models\User;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Wizard awal Data Usaha (FR-CO-01/02): perusahaan, cabang pusat, gudang, COA SAK EMKM,
 * akun default, kode pajak, pola penomoran, tahun buku, peran & hak akses.
 */
class CompanySetupService
{
    /** Modul untuk matriks Akses Grup (FR-ST-08). */
    public const MODULES = ['settings', 'ledger', 'cash_bank', 'sales', 'purchase', 'inventory', 'tax', 'report_financial', 'report_operational'];

    public const ACTIONS = ['view', 'create', 'update', 'delete', 'print', 'approve'];

    /** Matriks hak akses default (SRS 6.1). */
    public const ROLE_MATRIX = [
        'Pemilik' => ['settings' => 'v', 'ledger' => 'va', 'cash_bank' => 'va', 'sales' => 'va', 'purchase' => 'va', 'inventory' => 'v', 'tax' => 'v', 'report_financial' => 'v', 'report_operational' => 'v'],
        'Administrator' => ['*' => 'full'],
        'Akuntan' => ['settings' => 'v', 'ledger' => 'full', 'cash_bank' => 'full', 'sales' => 'vu', 'purchase' => 'vu', 'inventory' => 'vu', 'tax' => 'full', 'report_financial' => 'v', 'report_operational' => 'v'],
        'Staf Penjualan' => ['sales' => 'vcu', 'report_operational' => 'v'],
        'Staf Pembelian' => ['purchase' => 'vcu', 'report_operational' => 'v'],
        'Staf Gudang' => ['sales' => 'v', 'purchase' => 'v', 'inventory' => 'vcu', 'report_operational' => 'v'],
        'Kasir' => ['cash_bank' => 'vcu', 'sales' => 'v', 'purchase' => 'v', 'report_operational' => 'v'],
    ];

    /** Jenis dokumen => prefiks nomor. */
    public const NUMBER_PREFIXES = [
        'journal_entry' => 'JE', 'journal_voucher' => 'JV', 'expense_entry' => 'BB',
        'cash_receipt' => 'BKM', 'cash_payment' => 'BKK', 'bank_transfer' => 'TB',
        'sales_quotation' => 'SQ', 'sales_order' => 'SO', 'sales_delivery' => 'DO', 'sales_down_payment' => 'DPS',
        'sales_invoice' => 'SI', 'sales_receipt' => 'SR', 'sales_return' => 'RJ',
        'purchase_request' => 'PR', 'purchase_order' => 'PO', 'goods_receipt' => 'RI', 'purchase_down_payment' => 'DPP',
        'purchase_invoice' => 'PI', 'purchase_payment' => 'PP', 'purchase_return' => 'RB',
        'item_transfer' => 'IT', 'inventory_adjustment' => 'IA', 'stocktake_order' => 'SPK', 'stocktake_result' => 'SOH',
        'salary_record' => 'GJ',
    ];

    public function __construct(private CurrentCompany $current) {}

    /**
     * @param  array{code:string,name:string,start_date:string,is_pkp?:bool,business_category?:string,inventory_cost_method?:string,income_tax_scheme?:string}  $data
     */
    public function create(array $data, ?User $owner = null): Company
    {
        return DB::transaction(function () use ($data, $owner) {
            $company = Company::create($data + ['accounting_standard' => 'SAK_EMKM']);

            return $this->current->runAs($company->id, function () use ($company, $owner) {
                $branch = Branch::create(['code' => 'PST', 'name' => 'Kantor Pusat', 'is_head_office' => true]);
                Warehouse::create(['branch_id' => $branch->id, 'code' => 'UTM', 'name' => 'Gudang Utama']);
                Unit::create(['code' => 'PCS', 'name' => 'Pcs']);
                PaymentTerm::create(['code' => 'COD', 'name' => 'Tunai', 'is_cod' => true]);
                PaymentTerm::create(['code' => 'N30', 'name' => 'Net 30', 'due_days' => 30]);

                $this->createChartOfAccounts();
                $this->createTaxCodes();
                $this->createNumberFormats();
                $this->createFiscalYear(CarbonImmutable::parse($company->start_date)->year);
                $this->createRoles($company, $owner);

                return $company;
            });
        });
    }

    public function createChartOfAccounts(): void
    {
        $rows = require database_path('data/coa_sak_emkm.php');
        $parents = array_filter(array_column($rows, 3));
        $ids = [];
        $creditTypes = ['accum_depreciation', 'payable', 'other_current_liability', 'long_term_liability', 'equity', 'revenue', 'other_income'];
        $contra = ['sales_return' => 'D', 'sales_discount' => 'D', 'purchase_discount' => 'K'];

        foreach ($rows as [$code, $name, $type, $parent, $group, $key]) {
            $account = Account::create([
                'parent_id' => $parent ? $ids[$parent] : null,
                'code' => $code,
                'name' => $name,
                'type' => $type,
                'normal_balance' => $contra[$key] ?? (in_array($type, $creditTypes, true) ? 'K' : 'D'),
                'is_header' => in_array($code, $parents, true),
                'level' => $parent ? substr_count($code, '.') + (strlen(explode('.', $code)[0]) > 2 ? 3 : 2) : 1,
                'report_group' => $group,
                'system_key' => $key,
                'cash_flow_category' => in_array($type, ['revenue', 'cogs', 'expense'], true) ? 'operating' : null,
            ]);
            $ids[$code] = $account->id;
            if ($key) {
                AccountMapping::create(['key' => $key, 'account_id' => $account->id]);
            }
        }
    }

    public function createTaxCodes(): void
    {
        $acc = fn (string $key) => AccountMapping::where('key', $key)->value('account_id');

        $codes = [
            // [code, name, type, rate, withholding, dpp_other, object_code, sales_acc, purchase_acc]
            // Kode Objek Pajak (KOP) e-Bupot sengaja dikosongkan: isi dari daftar KOP Coretax yang berlaku.
            ['PPN', 'PPN 12% (DPP nilai lain 11/12)', 'ppn', '12', false, true, null, 'vat_out', 'vat_in'],
            ['PPN-MEWAH', 'PPN 12% barang mewah (DPP penuh)', 'ppn', '12', false, false, null, 'vat_out', 'vat_in'],
            ['PPH23-JASA', 'PPh 23 Jasa 2%', 'pph23', '2', true, false, null, 'prepaid_pph23', 'pph23_payable'],
            ['PPH23-SEWA', 'PPh 23 Sewa Harta 2%', 'pph23', '2', true, false, null, 'prepaid_pph23', 'pph23_payable'],
            ['PPH42-SEWA', 'PPh 4(2) Sewa Tanah/Bangunan 10%', 'pph4_2', '10', true, false, null, null, 'pph4_2_payable'],
            ['PPH22', 'PPh 22 1,5%', 'pph22', '1.5', true, false, null, 'prepaid_pph22', null],
            ['PPH-UMKM', 'PPh Final UMKM 0,5% (PP 55/2022)', 'pph_final_umkm', '0.5', false, false, null, null, 'pph_final_payable'],
        ];
        foreach ($codes as [$code, $name, $type, $rate, $wh, $dppOther, $obj, $s, $p]) {
            $tax = TaxCode::create([
                'code' => $code, 'name' => $name, 'type' => $type, 'rate' => $rate, 'is_withholding' => $wh,
                'use_dpp_other' => $dppOther, 'tax_object_code' => $obj,
                'sales_account_id' => $s ? $acc($s) : null, 'purchase_account_id' => $p ? $acc($p) : null,
            ]);
            if ($code === 'PPN') {
                // PPN 11% s.d. 2024; mulai 2025 tarif 12% dengan DPP nilai lain 11/12 (efektif 11%).
                TaxRate::create(['tax_code_id' => $tax->id, 'effective_from' => '2022-04-01', 'effective_to' => '2024-12-31', 'rate' => '11']);
                TaxRate::create(['tax_code_id' => $tax->id, 'effective_from' => '2025-01-01', 'rate' => '12', 'dpp_numerator' => 11, 'dpp_denominator' => 12]);
            } else {
                TaxRate::create(['tax_code_id' => $tax->id, 'effective_from' => '2022-01-01', 'rate' => $rate]);
            }
        }
    }

    public function createNumberFormats(): void
    {
        foreach (self::NUMBER_PREFIXES as $type => $prefix) {
            NumberFormat::create([
                'document_type' => $type,
                'name' => 'Default',
                'pattern' => $prefix.'/{YYYY}/{MM}/{SEQ:5}',
                'reset_period' => 'yearly',
            ]);
        }
    }

    public function createFiscalYear(int $year): FiscalYear
    {
        $fy = FiscalYear::create(['year' => $year, 'start_date' => "$year-01-01", 'end_date' => "$year-12-31"]);
        for ($m = 1; $m <= 12; $m++) {
            $start = CarbonImmutable::create($year, $m, 1);
            FiscalPeriod::create(['fiscal_year_id' => $fy->id, 'period' => $m, 'start_date' => $start, 'end_date' => $start->endOfMonth()]);
        }

        return $fy;
    }

    public function createRoles(Company $company, ?User $owner): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($company->id);

        foreach (self::MODULES as $module) {
            foreach (self::ACTIONS as $action) {
                Permission::findOrCreate("$module.$action", 'web');
            }
        }
        Permission::findOrCreate('posting.bypass-lock-date', 'web');

        $letters = ['v' => 'view', 'c' => 'create', 'u' => 'update', 'd' => 'delete', 'p' => 'print', 'a' => 'approve'];
        foreach (self::ROLE_MATRIX as $roleName => $matrix) {
            $role = Role::create(['name' => $roleName, 'guard_name' => 'web', 'company_id' => $company->id]);
            $perms = [];
            foreach (self::MODULES as $module) {
                $spec = $matrix['*'] ?? $matrix[$module] ?? '';
                $actions = $spec === 'full' ? self::ACTIONS : array_map(fn ($c) => $letters[$c], str_split($spec ?: ''));
                foreach (array_filter($actions) as $a) {
                    $perms[] = "$module.$a";
                }
            }
            if ($roleName === 'Administrator') {
                $perms[] = 'posting.bypass-lock-date';
            }
            $role->syncPermissions($perms);
        }

        if ($owner) {
            $owner->companies()->attach($company->id);
            $owner->assignRole('Administrator');
        }
        $registrar->forgetCachedPermissions();
    }
}
