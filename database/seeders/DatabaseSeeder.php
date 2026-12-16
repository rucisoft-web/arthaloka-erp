<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Setup\CompanySetupService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferenceDataSeeder::class);

        $admin = User::create([
            'name' => 'Administrator',
            'username' => 'admin',
            'email' => 'admin@arthaloka.local',
            'password' => 'password',
        ]);
        DB::table('users')->where('id', $admin->id)->update(['is_super_admin' => true]);

        app(CompanySetupService::class)->create([
            'code' => 'DEMO',
            'name' => 'PT Contoh Usaha',
            'business_category' => 'manufaktur',
            'start_date' => now()->startOfYear()->toDateString(),
            'is_pkp' => true,
            'inventory_cost_method' => 'average',
        ], $admin);
    }
}
