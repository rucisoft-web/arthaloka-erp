<?php

namespace App\Services\Posting\Rules;

use App\Models\Inventory\StockMovement;
use App\Services\Inventory\InventoryService;
use App\Services\Posting\AccountResolver;
use App\Services\Posting\JournalDraft;
use Illuminate\Database\Eloquent\Model;

/**
 * Penerimaan Barang: Dr Persediaan, Cr Barang Diterima Belum Ditagih (SRS 3.15, FR-PU-07).
 * Nilai = biaya masuk di kartu stok (harga PO, diperbarui ke harga faktur saat ditagih).
 */
class GoodsReceiptRule extends Concerns
{
    public function __construct(AccountResolver $accounts, private InventoryService $inventory)
    {
        parent::__construct($accounts);
    }

    public function build(Model $document, JournalDraft $draft): void
    {
        $costs = StockMovement::where('source_type', $document->getMorphClass())
            ->where('source_id', $document->getKey())
            ->pluck('total_cost', 'source_line_id');

        foreach ($document->lines()->with('item')->get() as $line) {
            $cost = (string) ($costs[$line->id] ?? '0');
            $item = $line->item;
            $draft->debitBase($this->accounts->pick('inventory', $item->inventory_account_id), $cost, $this->lineDims($line));
            $draft->creditBase($this->accounts->pick('unbilled_purchase', $item->unbilled_purchase_account_id), $cost, $this->lineDims($line));
        }
    }
}
