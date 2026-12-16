<?php

namespace App\Services\Posting\Rules;

use App\Models\Inventory\StockMovement;
use App\Services\Posting\JournalDraft;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Penyesuaian Persediaan (SRS 3.15, FR-IN-08): penambahan Dr Persediaan / Cr Akun Penyesuaian,
 * pengurangan sebaliknya sebesar HPP kartu stok. Saldo awal stok memakai Ekuitas Saldo Awal.
 */
class InventoryAdjustmentRule extends Concerns
{
    public function build(Model $document, JournalDraft $draft): void
    {
        $counter = $document->is_opening_balance
            ? $this->accounts->get('opening_balance_equity')
            : $document->adjustment_account_id;

        $costs = StockMovement::where('source_type', $document->getMorphClass())
            ->where('source_id', $document->getKey())
            ->pluck('total_cost', 'source_line_id');

        foreach ($document->lines()->with('item')->get() as $line) {
            $value = Money::abs((string) ($costs[$line->id] ?? '0'));
            $inventory = $this->accounts->pick('inventory', $line->item->inventory_account_id);
            $dims = $this->lineDims($line);
            if ($line->adjustment_type === 'in') {
                $draft->debitBase($inventory, $value, $dims)->creditBase($counter, $value, $dims);
            } else {
                $draft->debitBase($counter, $value, $dims)->creditBase($inventory, $value, $dims);
            }
        }
    }
}
