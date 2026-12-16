<?php

namespace App\Services\Documents;

use App\Enums\DocumentStatus;
use App\Jobs\RepostInventoryCost;
use App\Models\Inventory\InventoryAdjustment;
use App\Models\Ledger\JournalEntry;
use App\Models\Purchase\GoodsReceipt;
use App\Models\Purchase\PurchaseDownPayment;
use App\Models\Purchase\PurchaseInvoice;
use App\Models\Purchase\PurchasePayment;
use App\Models\Sales\SalesDelivery;
use App\Models\Sales\SalesDownPayment;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesReceipt;
use App\Models\System\DocumentCharge;
use App\Services\Inventory\InventoryService;
use App\Services\Posting\Contracts\Postable;
use App\Services\Posting\PostingException;
use App\Services\Posting\PostingService;
use App\Services\Tax\TaxDocumentService;
use App\Services\Tax\TaxRateResolver;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Alur posting dokumen operasional dalam satu transaksi database (NFR-04):
 * hitung nilai → kartu stok & HPP → jurnal (PostingService) → catatan pajak → status dokumen sumber.
 * Dokumen lain yang HPP-nya berubah karena transaksi mundur tanggal diposting ulang lewat antrean.
 */
class DocumentPostingWorkflow
{
    public function __construct(
        private DocumentCalculator $calculator,
        private InventoryService $inventory,
        private PostingService $posting,
        private TaxDocumentService $taxDocuments,
        private DocumentStatusService $statuses,
        private TaxRateResolver $rates,
    ) {}

    public function post(Model&Postable $document): JournalEntry
    {
        if ($document->status === DocumentStatus::Void) {
            throw new PostingException('Dokumen yang sudah dibatalkan tidak dapat diposting.');
        }

        $affected = [];
        $entry = DB::transaction(function () use ($document, &$affected) {
            $this->prepare($document);
            $affected = $this->syncStock($document);
            $this->storeIssuedCost($document);

            $entry = $this->posting->post($document);

            if (in_array($document->status, [DocumentStatus::Draft, DocumentStatus::PendingApproval], true)) {
                $document->forceFill(['status' => DocumentStatus::Approved])->save();
            }
            $this->taxDocuments->sync($document->fresh());
            $this->statuses->refreshAfter($document->fresh());

            return $entry;
        });

        $this->dispatchRepost($affected);

        return $entry;
    }

    public function void(Model&Postable $document, string $reason): ?JournalEntry
    {
        if ($this->statuses->hasActiveChildren($document)) {
            throw new PostingException("Dokumen {$document->number} sudah diproses dokumen lain; batalkan dokumen turunannya terlebih dahulu.");
        }

        $affected = [];
        $reversal = DB::transaction(function () use ($document, $reason, &$affected) {
            $affected = $this->inventory->remove($document);
            $reversal = $this->posting->void($document, $reason);
            $this->taxDocuments->cancel($document);
            $this->statuses->refreshAfter($document->fresh());

            return $reversal;
        });

        $this->dispatchRepost($affected);

        return $reversal;
    }

    /**
     * Posting ulang jurnal karena HPP berubah (tanpa mengubah kartu stok yang sudah dihitung ulang).
     */
    public function repostCost(Model&Postable $document): void
    {
        if ($document->status === DocumentStatus::Void || ! $document->journal_entry_id) {
            return;
        }
        DB::transaction(function () use ($document) {
            $this->storeIssuedCost($document);
            $this->posting->post($document);
        });
    }

    private function prepare(Model $document): void
    {
        match (true) {
            $document instanceof SalesInvoice => $this->calculator->calculate($document),
            $document instanceof PurchaseInvoice => $this->preparePurchaseInvoice($document),
            $document instanceof SalesDownPayment, $document instanceof PurchaseDownPayment => $this->calculateDownPayment($document),
            $document instanceof GoodsReceipt => $this->prepareGoodsReceipt($document),
            $document instanceof SalesDelivery, $document instanceof InventoryAdjustment => $this->calculator->normalizeQuantities($document),
            $document instanceof SalesReceipt, $document instanceof PurchasePayment => $this->sumAllocations($document),
            default => null,
        };
    }

    /**
     * @return list<array{0:string,1:int}>
     */
    private function syncStock(Model $document): array
    {
        $date = CarbonImmutable::parse($document->date)->toDateString();
        $rate = (string) ($document->getAttributes()['exchange_rate'] ?? '1');
        $lines = [];

        if ($document instanceof GoodsReceipt) {
            foreach ($document->lines as $l) {
                $lines[] = $this->movement($l, (string) $l->qty_base, Money::div(Money::mul((string) $l->line_total, $rate, 6), (string) $l->qty_base, 4));
            }
        } elseif ($document instanceof PurchaseInvoice) {
            foreach ($document->lines as $l) {
                if (! $l->goods_receipt_line_id && ! $document->is_advance_billing && ! $document->is_opening_balance) {
                    $value = Money::mul(Money::add((string) $l->dpp_amount, (string) $l->landed_cost_amount), $rate, 6);
                    $lines[] = $this->movement($l, (string) $l->qty_base, Money::div($value, (string) $l->qty_base, 4));
                }
            }
        } elseif ($document instanceof SalesDelivery) {
            foreach ($document->lines as $l) {
                $lines[] = $this->movement($l, Money::neg((string) $l->qty_base));
            }
        } elseif ($document instanceof SalesInvoice) {
            foreach ($document->lines as $l) {
                if (! $l->sales_delivery_line_id && ! $document->is_advance_billing && ! $document->is_opening_balance) {
                    $lines[] = $this->movement($l, Money::neg((string) $l->qty_base));
                }
            }
        } elseif ($document instanceof InventoryAdjustment) {
            foreach ($document->lines as $l) {
                $in = $l->adjustment_type === 'in';
                $lines[] = $this->movement($l, $in ? (string) $l->qty_base : Money::neg((string) $l->qty_base), $in ? (string) $l->unit_cost : null);
            }
        } else {
            return [];
        }

        return $this->inventory->sync($document, $date, $lines);
    }

    /** @return array{item_id:int, warehouse_id:int, qty:string, unit_cost:string|null, source_line_id:int, serial_or_batch:string|null} */
    private function movement(Model $line, string $qty, ?string $unitCost = null): array
    {
        if (! $line->warehouse_id && $line->item->type === 'inventory') {
            throw new PostingException("Gudang untuk barang {$line->item->code} belum diisi.");
        }

        return [
            'item_id' => $line->item_id,
            'warehouse_id' => (int) $line->warehouse_id,
            'qty' => $qty,
            'unit_cost' => $unitCost,
            'source_line_id' => $line->id,
            'serial_or_batch' => $line->serial_or_batch ?? null,
        ];
    }

    /** Simpan HPP dari kartu stok ke baris pengiriman/faktur penjualan (dibaca aturan jurnal & laporan laba kotor). */
    private function storeIssuedCost(Model $document): void
    {
        if ($document instanceof SalesDelivery) {
            $costs = $this->inventory->issuedCostByLine($document);
            foreach ($document->lines()->get() as $l) {
                $cost = $costs[$l->id] ?? '0';
                $l->update(['cost_amount' => $cost, 'unit_cost' => Money::div($cost, (string) $l->qty_base, 4)]);
            }
        } elseif ($document instanceof SalesInvoice) {
            $costs = $this->inventory->issuedCostByLine($document);
            foreach ($document->lines()->with('salesDeliveryLine')->get() as $l) {
                if ($dl = $l->salesDeliveryLine) {
                    $cost = Money::round(Money::mul((string) $dl->unit_cost, (string) $l->qty_base, 6), 4);
                    if (Money::cmp((string) $l->qty_base, (string) $dl->qty_base) === 0) {
                        $cost = (string) $dl->cost_amount;
                    }
                } else {
                    $cost = $costs[$l->id] ?? '0';
                }
                $l->update(['cost_amount' => $cost, 'unit_cost' => Money::div($cost, (string) $l->qty_base, 4)]);
            }
        }
    }

    private function preparePurchaseInvoice(PurchaseInvoice $invoice): void
    {
        $this->calculator->calculate($invoice);
        $this->allocateLandedCost($invoice);
        $invoice->load('lines.goodsReceiptLine.goodsReceipt');

        // Harga di Penerimaan Barang mengikuti faktur agar nilai persediaan = nilai tagihan.
        $receipts = [];
        foreach ($invoice->lines as $l) {
            $gl = $l->goodsReceiptLine;
            if (! $gl || Money::isZero((string) $l->qty_base)) {
                continue;
            }
            $perBase = Money::div(Money::add((string) $l->dpp_amount, (string) $l->landed_cost_amount), (string) $l->qty_base, 8);
            $gl->update([
                'unit_price' => Money::round(Money::mul($perBase, (string) ($gl->unit_ratio ?: '1'), 8), 4),
                'line_total' => Money::round(Money::mul($perBase, (string) $gl->qty_base, 8), 4),
            ]);
            $receipts[$gl->goods_receipt_id] = $gl->goodsReceipt;
        }
        foreach ($receipts as $receipt) {
            if ($receipt->journal_entry_id && $receipt->status !== DocumentStatus::Void) {
                $receipt->refresh();
                $affected = $this->syncStock($receipt);
                $this->posting->post($receipt);
                $this->dispatchRepost($affected);
            }
        }
    }

    /** Biaya Lainnya dengan "alokasikan ke HPP" dibagi ke baris barang persediaan menurut nilai atau kuantitas. */
    private function allocateLandedCost(PurchaseInvoice $invoice): void
    {
        $charges = DocumentCharge::where('chargeable_type', $invoice->getMorphClass())
            ->where('chargeable_id', $invoice->id)->where('allocate_to_cost', true)->get();
        $stockLines = $invoice->lines->filter(fn ($l) => $l->item->type === 'inventory')->values();

        foreach ($invoice->lines as $l) {
            $l->landed_cost_amount = '0';
        }
        foreach ($charges as $charge) {
            $byQty = $charge->allocation_method === 'qty';
            $basis = Money::sum($stockLines->map(fn ($l) => $byQty ? (string) $l->qty_base : (string) $l->dpp_amount));
            $allocated = '0';
            foreach ($stockLines as $i => $l) {
                $share = $i === $stockLines->count() - 1
                    ? Money::sub((string) $charge->amount, $allocated)
                    : Money::round(Money::mul((string) $charge->amount, Money::div($byQty ? (string) $l->qty_base : (string) $l->dpp_amount, $basis, 10), 10), 2);
                $l->landed_cost_amount = Money::add((string) $l->landed_cost_amount, $share);
                $allocated = Money::add($allocated, $share);
            }
        }
        foreach ($invoice->lines as $l) {
            if ($l->isDirty('landed_cost_amount')) {
                $l->save();
            }
        }
    }

    private function prepareGoodsReceipt(GoodsReceipt $receipt): void
    {
        foreach ($receipt->lines as $l) {
            $l->qty_base = Money::mul((string) $l->qty, (string) ($l->unit_ratio ?: '1'), 6);
            if ($l->purchase_order_line_id && Money::isZero((string) $l->unit_price)) {
                $po = $l->purchaseOrderLine;
                $l->unit_price = Money::div((string) $po->dpp_amount, (string) $po->qty, 4);
            }
            $l->line_total = Money::round(Money::mul((string) $l->qty, (string) $l->unit_price, 6), 4);
            $l->save();
        }
    }

    private function calculateDownPayment(SalesDownPayment|PurchaseDownPayment $dp): void
    {
        $r = $this->rates->resolve($dp->tax_code_id, CarbonImmutable::parse($dp->date));
        $amount = (string) $dp->dpp_amount;
        if ($dp->tax_inclusive && $dp->tax_code_id) {
            $gross = (string) $dp->total;
            $amount = Money::round(bcdiv($gross, bcadd('1', $r['effective'], 10), 10), 2);
        }
        $tax = Money::round(bcmul($amount, $r['effective'], 10), 2);
        $attrs = ['dpp_amount' => $amount, 'tax_amount' => $tax, 'total' => Money::add($amount, $tax)];
        if ($dp instanceof SalesDownPayment) {
            $attrs['dpp_other_amount'] = Money::round(Money::div(Money::mul($amount, (string) $r['numerator'], 6), (string) $r['denominator'], 6), 2);
        }
        $dp->forceFill($attrs)->save();
    }

    private function sumAllocations(SalesReceipt|PurchasePayment $payment): void
    {
        $payment->forceFill(['amount' => Money::sum($payment->allocations->pluck('amount'))])->save();
    }

    /** @param list<array{0:string,1:int}> $affected */
    private function dispatchRepost(array $affected): void
    {
        if ($affected !== []) {
            RepostInventoryCost::dispatch($affected)->afterCommit();
        }
    }
}
