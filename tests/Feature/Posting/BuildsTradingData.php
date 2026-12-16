<?php

namespace Tests\Feature\Posting;

use App\Models\CashBank\BankAccount;
use App\Models\Inventory\InventoryAdjustment;
use App\Models\Inventory\Item;
use App\Models\Inventory\Unit;
use App\Models\Inventory\Warehouse;
use App\Models\Ledger\JournalEntry;
use App\Models\Purchase\Vendor;
use App\Models\Sales\Customer;
use App\Models\Tax\TaxCode;
use App\Services\Documents\DocumentPostingWorkflow;
use App\Support\Money;

/**
 * Data master dan pembantu untuk uji alur posting.
 */
trait BuildsTradingData
{
    protected Item $item;

    protected Warehouse $warehouse;

    protected Customer $customer;

    protected Vendor $vendor;

    protected BankAccount $bank;

    protected int $ppn;

    protected int $docSeq = 0;

    protected function setUpTradingData(): void
    {
        $this->warehouse = Warehouse::firstOrFail();
        $this->item = Item::create(['code' => 'BK-001', 'name' => 'Buku Tulis', 'type' => 'inventory', 'base_unit_id' => Unit::value('id')]);
        $this->customer = Customer::create(['code' => 'C001', 'name' => 'Toko Maju', 'tax_id_type' => 'npwp', 'tax_id_number' => '0012345678901000', 'nitku' => '0012345678901000000000']);
        $this->vendor = Vendor::create(['code' => 'V001', 'name' => 'CV Kertas', 'tax_id_number' => '0098765432101000']);
        $this->bank = BankAccount::create(['account_id' => $this->account('bank_bca'), 'kind' => 'bank', 'bank_code' => 'BCA']);
        $this->ppn = TaxCode::where('code', 'PPN')->value('id');
    }

    protected function workflow(): DocumentPostingWorkflow
    {
        return app(DocumentPostingWorkflow::class);
    }

    protected function no(string $prefix): string
    {
        return $prefix.'-'.(++$this->docSeq);
    }

    /** @param array<string, mixed> $extra */
    protected function line(array $extra = []): array
    {
        return $extra + [
            'company_id' => $this->company->id,
            'item_id' => $this->item->id,
            'unit_id' => $this->item->base_unit_id,
            'warehouse_id' => $this->warehouse->id,
        ];
    }

    protected function stockIn(string $date, string $qty, string $unitCost, ?Item $item = null): InventoryAdjustment
    {
        $adj = InventoryAdjustment::create([
            'number' => $this->no('IA'), 'date' => $date, 'adjustment_account_id' => $this->account('inventory_adjustment'),
        ]);
        $adj->lines()->create($this->line(['item_id' => ($item ?? $this->item)->id, 'adjustment_type' => 'in', 'qty' => $qty, 'unit_cost' => $unitCost]));
        $this->workflow()->post($adj);

        return $adj;
    }

    /** @return array<string, string> saldo bersih (debit - kredit) per system_key akun untuk satu jurnal */
    protected function journalNet(JournalEntry $entry): array
    {
        $out = [];
        foreach ($entry->lines()->with('account')->get() as $line) {
            $key = $line->account->system_key ?? $line->account->code;
            $out[$key] = Money::add($out[$key] ?? '0', Money::sub((string) $line->debit, (string) $line->credit));
        }

        return $out;
    }

    protected function assertMoney(string $expected, string|int|null $actual, string $message = ''): void
    {
        $this->assertSame(0, bccomp($expected, (string) $actual, 4), $message.' expected '.$expected.', got '.$actual);
    }
}
