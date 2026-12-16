<?php

namespace Tests\Feature;

use App\Models\Core\Company;
use App\Models\Ledger\AccountMapping;
use App\Models\User;
use App\Services\Setup\CompanySetupService;
use App\Support\Tenancy\CurrentCompany;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class ArthalokaTestCase extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferenceDataSeeder::class);
        $this->user = User::create(['name' => 'Akuntan', 'email' => 'akuntan@test.local', 'password' => 'secret']);
        $this->company = $this->makeCompany('A');
        $this->actingAs($this->user);
    }

    protected function makeCompany(string $code, string $startDate = '2026-01-01'): Company
    {
        $company = app(CompanySetupService::class)->create([
            'code' => $code, 'name' => "PT $code", 'start_date' => $startDate, 'is_pkp' => true,
        ], $this->user);
        app(CurrentCompany::class)->set($company->id);
        setPermissionsTeamId($company->id);

        return $company;
    }

    protected function account(string $systemKey): int
    {
        return AccountMapping::where('key', $systemKey)->value('account_id');
    }
}
