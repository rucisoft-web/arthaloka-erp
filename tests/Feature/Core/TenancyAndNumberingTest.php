<?php

namespace Tests\Feature\Core;

use App\Models\Ledger\Account;
use App\Models\Sales\Customer;
use App\Services\Numbering\NumberingService;
use App\Support\Tenancy\CurrentCompany;
use Tests\Feature\ArthalokaTestCase;

class TenancyAndNumberingTest extends ArthalokaTestCase
{
    public function test_company_data_is_isolated(): void
    {
        $a = $this->company;
        Customer::create(['code' => 'C-A', 'name' => 'Pelanggan A']);

        $b = $this->makeCompany('B'); // konteks sekarang Data Usaha B
        Customer::create(['code' => 'C-B', 'name' => 'Pelanggan B']);

        $this->assertSame(['C-B'], Customer::pluck('code')->all());
        $this->assertSame($b->id, Account::first()->company_id);

        app(CurrentCompany::class)->set($a->id);
        $this->assertSame(['C-A'], Customer::pluck('code')->all());
        $this->assertSame(0, Account::where('company_id', $b->id)->count(), 'global scope menahan query lintas Data Usaha');
    }

    public function test_numbers_are_sequential_and_reset_yearly(): void
    {
        $svc = app(NumberingService::class);

        $this->assertSame('SI/2026/05/00001', $svc->next('sales_invoice', new \DateTime('2026-05-02')));
        $this->assertSame('SI/2026/06/00002', $svc->next('sales_invoice', new \DateTime('2026-06-02')));
        $this->assertSame('SI/2027/01/00001', $svc->next('sales_invoice', new \DateTime('2027-01-03')));
    }

    public function test_company_setup_builds_sak_emkm_chart_and_tax_codes(): void
    {
        $this->assertSame('SAK_EMKM', $this->company->accounting_standard);
        $this->assertTrue(Account::where('code', '1101')->value('is_header'));
        $this->assertSame('K', Account::where('system_key', 'vat_out')->value('normal_balance'));
        $this->assertSame('D', Account::where('system_key', 'sales_return')->value('normal_balance'));
        $this->assertDatabaseHas('tax_rates', ['rate' => '12.000000', 'dpp_numerator' => 11, 'dpp_denominator' => 12]);
        $this->assertTrue($this->user->hasRole('Administrator'));
        $this->assertTrue($this->user->can('ledger.approve'));
    }
}
