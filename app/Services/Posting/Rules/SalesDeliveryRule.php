<?php

namespace App\Services\Posting\Rules;

use App\Services\Posting\JournalDraft;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengiriman Pesanan: Dr Barang Terkirim Belum Ditagih, Cr Persediaan sebesar HPP kartu stok (FR-SL-06).
 */
class SalesDeliveryRule extends Concerns
{
    public function build(Model $document, JournalDraft $draft): void
    {
        foreach ($document->lines()->with('item')->get() as $line) {
            $item = $line->item;
            if ($item->type !== 'inventory') {
                continue;
            }
            $dims = $this->lineDims($line);
            $draft->debitBase($this->accounts->pick('delivered_not_invoiced', $item->delivered_goods_account_id), (string) $line->cost_amount, $dims);
            $draft->creditBase($this->accounts->pick('inventory', $item->inventory_account_id), (string) $line->cost_amount, $dims);
        }
    }
}
