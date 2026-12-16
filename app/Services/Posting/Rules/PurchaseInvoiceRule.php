<?php

namespace App\Services\Posting\Rules;

use App\Models\Inventory\StockMovement;
use App\Services\Posting\JournalDraft;
use App\Services\Posting\PostingException;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Faktur Pembelian (SRS 3.15, FR-PU-08):
 * Dr Barang Diterima Belum Ditagih (baris dari penerimaan) / Persediaan (barang langsung) / Beban (jasa),
 * Dr PPN Masukan; Cr Uang Muka Pembelian (pemotongan), Cr Utang Usaha.
 * Biaya Lainnya yang dialokasikan ke HPP sudah masuk landed_cost_amount baris.
 */
class PurchaseInvoiceRule extends Concerns
{
    public function build(Model $document, JournalDraft $draft): void
    {
        $vendor = $document->vendor;
        $partner = $this->partner('vendor', $vendor->id);
        $payable = $this->accounts->pick('accounts_payable', $vendor->payable_account_id);

        if ($document->is_opening_balance) {
            $draft->debit($this->accounts->get('opening_balance_equity'), (string) $document->total);
            $draft->credit($payable, (string) $document->total, $partner);

            return;
        }

        $stockCost = StockMovement::where('source_type', $document->getMorphClass())
            ->where('source_id', $document->getKey())
            ->pluck('total_cost', 'source_line_id');

        foreach ($document->lines()->with('item')->get() as $line) {
            $item = $line->item;
            $value = Money::add((string) $line->dpp_amount, (string) $line->landed_cost_amount);
            $dims = $this->lineDims($line);

            if ($item->type === 'inventory' && ($line->goods_receipt_line_id || $document->is_advance_billing)) {
                $draft->debit($this->accounts->pick('unbilled_purchase', $item->unbilled_purchase_account_id), $value, $dims);
            } elseif ($item->type === 'inventory') {
                $draft->debitBase($this->accounts->pick('inventory', $item->inventory_account_id), (string) ($stockCost[$line->id] ?? '0'), $dims);
            } else {
                $account = $line->account_id ?? $item->expense_account_id ?? $vendor->purchase_account_id
                    ?? throw new PostingException("Akun beban untuk {$item->code} belum diatur.");
                $draft->debit($account, $value, $dims);
            }
        }

        $taxes = $this->groupTax($document->lines->map(fn ($l) => [$l->tax_code_id, (string) $l->tax_amount]));
        foreach ($this->charges($document) as $charge) {
            if (! $charge->allocate_to_cost) {
                $draft->debit($charge->account_id, (string) $charge->amount, ['memo' => $charge->memo]);
            }
            $taxes = $this->mergeTax($taxes, $charge->tax_code_id, (string) $charge->tax_amount);
        }
        foreach ($taxes as $codeId => $amount) {
            $draft->debit($this->taxAccount($codeId, 'purchase'), $amount);
        }

        $deducted = '0';
        foreach ($document->downPayments()->with('purchaseDownPayment')->get() as $dp) {
            $draft->credit($this->accounts->pick('purchase_down_payment', $vendor->down_payment_account_id), (string) $dp->amount, $partner);
            if ($dp->purchaseDownPayment->tax_code_id && ! Money::isZero((string) $dp->tax_amount)) {
                $draft->credit($this->taxAccount($dp->purchaseDownPayment->tax_code_id, 'purchase'), (string) $dp->tax_amount);
            }
            $deducted = Money::add($deducted, (string) $dp->amount, (string) $dp->tax_amount);
        }

        $draft->credit($payable, Money::sub((string) $document->total, $deducted), $partner);
    }

    /**
     * @param  array<int, string>  $taxes
     * @return array<int, string>
     */
    private function mergeTax(array $taxes, ?int $codeId, string $amount): array
    {
        if ($codeId && ! Money::isZero($amount)) {
            $taxes[$codeId] = Money::add($taxes[$codeId] ?? '0', $amount);
        }

        return $taxes;
    }
}
