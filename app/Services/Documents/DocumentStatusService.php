<?php

namespace App\Services\Documents;

use App\Enums\DocumentStatus;
use App\Models\Purchase\GoodsReceipt;
use App\Models\Purchase\GoodsReceiptLine;
use App\Models\Purchase\PurchaseDownPayment;
use App\Models\Purchase\PurchaseInvoice;
use App\Models\Purchase\PurchaseInvoiceLine;
use App\Models\Purchase\PurchaseOrder;
use App\Models\Purchase\PurchaseOrderLine;
use App\Models\Purchase\PurchasePayment;
use App\Models\Sales\SalesDelivery;
use App\Models\Sales\SalesDeliveryLine;
use App\Models\Sales\SalesDownPayment;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesInvoiceLine;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesOrderLine;
use App\Models\Sales\SalesReceipt;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung ulang kuantitas terproses dan status dokumen sumber setiap kali dokumen turunan
 * disimpan atau dibatalkan (FR-G-03, FR-G-04; Spesifikasi form bagian 7).
 * Nilai qty_* di baris sumber adalah cache: sumber kebenarannya baris dokumen turunan yang tidak batal.
 */
class DocumentStatusService
{
    public function refreshAfter(Model $document): void
    {
        match (true) {
            $document instanceof SalesDelivery => $this->refreshSalesOrders($this->orderIdsFrom($document->lines()->pluck('sales_order_line_id'))),
            $document instanceof SalesInvoice => $this->afterSalesInvoice($document),
            $document instanceof SalesReceipt => $this->afterSalesReceipt($document),
            $document instanceof GoodsReceipt => $this->refreshPurchaseOrders($this->poIdsFrom($document->lines()->pluck('purchase_order_line_id'))),
            $document instanceof PurchaseInvoice => $this->afterPurchaseInvoice($document),
            $document instanceof PurchasePayment => $this->afterPurchasePayment($document),
            default => null,
        };
    }

    /** Dokumen yang sudah diambil dokumen lain tidak boleh dibatalkan sebelum turunannya dibatalkan. */
    public function hasActiveChildren(Model $document): bool
    {
        $active = fn (Builder $q, string $rel) => $q->whereHas($rel, fn ($h) => $h->where('status', '!=', DocumentStatus::Void->value));

        return match (true) {
            $document instanceof SalesDelivery => $active(SalesInvoiceLine::whereIn('sales_delivery_line_id', $document->lines()->select('id')), 'salesInvoice')->exists(),
            $document instanceof SalesInvoice => DB::table('sales_receipt_allocations as a')->join('sales_receipts as r', 'r.id', '=', 'a.sales_receipt_id')
                ->where('a.sales_invoice_id', $document->id)->where('r.status', '!=', 'void')->exists(),
            $document instanceof GoodsReceipt => $active(PurchaseInvoiceLine::whereIn('goods_receipt_line_id', $document->lines()->select('id')), 'purchaseInvoice')->exists(),
            $document instanceof PurchaseInvoice => DB::table('purchase_payment_allocations as a')->join('purchase_payments as p', 'p.id', '=', 'a.purchase_payment_id')
                ->where('a.purchase_invoice_id', $document->id)->where('p.status', '!=', 'void')->exists(),
            default => false,
        };
    }

    private function afterSalesInvoice(SalesInvoice $invoice): void
    {
        $lines = $invoice->lines()->get(['sales_order_line_id', 'sales_delivery_line_id']);
        $this->refreshSalesOrders($this->orderIdsFrom($lines->pluck('sales_order_line_id')));

        $deliveryLineIds = $lines->pluck('sales_delivery_line_id')->filter()->unique();
        foreach (SalesDeliveryLine::whereIn('id', $deliveryLineIds)->get() as $dl) {
            $dl->update(['qty_invoiced' => $this->activeSum(SalesInvoiceLine::where('sales_delivery_line_id', $dl->id), 'salesInvoice')]);
        }
        foreach (SalesDelivery::whereIn('id', SalesDeliveryLine::whereIn('id', $deliveryLineIds)->select('sales_delivery_id'))->get() as $delivery) {
            $this->setProgressStatus($delivery, $delivery->lines()->get(), 'qty_invoiced');
        }

        foreach ($invoice->downPayments as $dp) {
            $this->refreshSalesDownPayment($dp->sales_down_payment_id);
        }
        $this->refreshSalesInvoice($invoice->id);
    }

    private function afterSalesReceipt(SalesReceipt $receipt): void
    {
        foreach ($receipt->allocations as $alloc) {
            if ($alloc->sales_invoice_id) {
                $this->refreshSalesInvoice($alloc->sales_invoice_id);
            }
            if ($alloc->sales_down_payment_id) {
                $this->refreshSalesDownPayment($alloc->sales_down_payment_id);
            }
        }
    }

    private function afterPurchaseInvoice(PurchaseInvoice $invoice): void
    {
        $lines = $invoice->lines()->get(['purchase_order_line_id', 'goods_receipt_line_id']);
        $this->refreshPurchaseOrders($this->poIdsFrom($lines->pluck('purchase_order_line_id')));

        $grLineIds = $lines->pluck('goods_receipt_line_id')->filter()->unique();
        foreach (GoodsReceiptLine::whereIn('id', $grLineIds)->get() as $gl) {
            $gl->update(['qty_invoiced' => $this->activeSum(PurchaseInvoiceLine::where('goods_receipt_line_id', $gl->id), 'purchaseInvoice')]);
        }
        foreach (GoodsReceipt::whereIn('id', GoodsReceiptLine::whereIn('id', $grLineIds)->select('goods_receipt_id'))->get() as $gr) {
            $this->setProgressStatus($gr, $gr->lines()->get(), 'qty_invoiced');
        }

        foreach ($invoice->downPayments as $dp) {
            $this->refreshPurchaseDownPayment($dp->purchase_down_payment_id);
        }
        $this->refreshPurchaseInvoice($invoice->id);
    }

    private function afterPurchasePayment(PurchasePayment $payment): void
    {
        foreach ($payment->allocations as $alloc) {
            if ($alloc->purchase_invoice_id) {
                $this->refreshPurchaseInvoice($alloc->purchase_invoice_id);
            }
            if ($alloc->purchase_down_payment_id) {
                $this->refreshPurchaseDownPayment($alloc->purchase_down_payment_id);
            }
        }
    }

    /** @param iterable<int> $orderIds */
    private function refreshSalesOrders(iterable $orderIds): void
    {
        foreach (SalesOrder::whereIn('id', collect($orderIds))->get() as $order) {
            $lines = $order->lines()->get();
            foreach ($lines as $line) {
                $line->update([
                    'qty_delivered' => $this->activeSum(SalesDeliveryLine::where('sales_order_line_id', $line->id), 'salesDelivery'),
                    'qty_invoiced' => $this->activeSum(SalesInvoiceLine::where('sales_order_line_id', $line->id)->whereNull('sales_delivery_line_id'), 'salesInvoice'),
                ]);
            }
            $this->setProgressStatus($order, $lines->each(fn ($l) => $l->processed = Money::add((string) $l->qty_delivered, (string) $l->qty_invoiced)), 'processed');
        }
    }

    /** @param iterable<int> $poIds */
    private function refreshPurchaseOrders(iterable $poIds): void
    {
        foreach (PurchaseOrder::whereIn('id', collect($poIds))->get() as $po) {
            $lines = $po->lines()->get();
            foreach ($lines as $line) {
                $line->update([
                    'qty_received' => $this->activeSum(GoodsReceiptLine::where('purchase_order_line_id', $line->id), 'goodsReceipt'),
                    'qty_invoiced' => $this->activeSum(PurchaseInvoiceLine::where('purchase_order_line_id', $line->id)->whereNull('goods_receipt_line_id'), 'purchaseInvoice'),
                ]);
            }
            $this->setProgressStatus($po, $lines->each(fn ($l) => $l->processed = Money::add((string) $l->qty_received, (string) $l->qty_invoiced)), 'processed');
        }
    }

    private function refreshSalesInvoice(int $id): void
    {
        $invoice = SalesInvoice::findOrFail($id);
        $paid = (string) (DB::table('sales_receipt_allocations as a')->join('sales_receipts as r', 'r.id', '=', 'a.sales_receipt_id')
            ->where('a.sales_invoice_id', $id)->where('r.status', '!=', 'void')
            ->selectRaw('COALESCE(SUM(a.amount + a.discount_amount + a.pph_amount), 0) AS s')->value('s'));
        $this->setPaymentStatus($invoice, $paid);
    }

    private function refreshPurchaseInvoice(int $id): void
    {
        $invoice = PurchaseInvoice::findOrFail($id);
        $paid = (string) (DB::table('purchase_payment_allocations as a')->join('purchase_payments as p', 'p.id', '=', 'a.purchase_payment_id')
            ->where('a.purchase_invoice_id', $id)->where('p.status', '!=', 'void')
            ->selectRaw('COALESCE(SUM(a.amount + a.discount_amount + a.pph_amount), 0) AS s')->value('s'));
        $this->setPaymentStatus($invoice, $paid);
    }

    private function refreshSalesDownPayment(int $id): void
    {
        $dp = SalesDownPayment::findOrFail($id);
        $used = (string) DB::table('sales_invoice_down_payments as d')->join('sales_invoices as i', 'i.id', '=', 'd.sales_invoice_id')
            ->where('d.sales_down_payment_id', $id)->where('i.status', '!=', 'void')->sum(DB::raw('d.amount + d.tax_amount'));
        $paid = (string) DB::table('sales_receipt_allocations as a')->join('sales_receipts as r', 'r.id', '=', 'a.sales_receipt_id')
            ->where('a.sales_down_payment_id', $id)->where('r.status', '!=', 'void')->sum('a.amount');
        $dp->update(['used_amount' => $used, 'paid_amount' => $paid]);
    }

    private function refreshPurchaseDownPayment(int $id): void
    {
        $dp = PurchaseDownPayment::findOrFail($id);
        $used = (string) DB::table('purchase_invoice_down_payments as d')->join('purchase_invoices as i', 'i.id', '=', 'd.purchase_invoice_id')
            ->where('d.purchase_down_payment_id', $id)->where('i.status', '!=', 'void')->sum(DB::raw('d.amount + d.tax_amount'));
        $paid = (string) DB::table('purchase_payment_allocations as a')->join('purchase_payments as p', 'p.id', '=', 'a.purchase_payment_id')
            ->where('a.purchase_down_payment_id', $id)->where('p.status', '!=', 'void')->sum('a.amount');
        $dp->update(['used_amount' => $used, 'paid_amount' => $paid]);
    }

    /** Belum lunas → Disetujui, lunas sebagian → Diproses Sebagian, lunas → Selesai. */
    private function setPaymentStatus(SalesInvoice|PurchaseInvoice $invoice, string $paid): void
    {
        if ($invoice->status === DocumentStatus::Void) {
            return;
        }
        $deducted = Money::sum($invoice->downPayments->map(fn ($d) => Money::add((string) $d->amount, (string) $d->tax_amount)));
        $balance = Money::sub(Money::sub(Money::sub((string) $invoice->total, $deducted), (string) $invoice->returned_amount), $paid);
        $status = match (true) {
            Money::cmp($balance, '0') <= 0 => DocumentStatus::Completed,
            Money::cmp($paid, '0') > 0 => DocumentStatus::Partial,
            default => DocumentStatus::Approved,
        };
        $invoice->forceFill(['paid_amount' => $paid, 'balance_due' => $balance, 'down_payment_amount' => $deducted, 'status' => $status])->save();
    }

    /** @param iterable<Model> $lines */
    private function setProgressStatus(Model $document, iterable $lines, string $processedField): void
    {
        if (in_array($document->status, [DocumentStatus::Void, DocumentStatus::Closed], true)) {
            return;
        }
        $any = false;
        $all = true;
        foreach ($lines as $line) {
            $done = (string) $line->{$processedField};
            $any = $any || Money::cmp($done, '0') > 0;
            $all = $all && Money::cmp($done, (string) $line->qty_base) >= 0;
        }
        $status = match (true) {
            $all && $any => DocumentStatus::Completed,
            $any => DocumentStatus::Partial,
            default => $document->status === DocumentStatus::Draft ? DocumentStatus::Draft : DocumentStatus::Approved,
        };
        $document->forceFill(['status' => $status])->save();
    }

    private function activeSum(Builder $lines, string $headerRelation): string
    {
        return (string) $lines->whereHas($headerRelation, fn ($q) => $q->where('status', '!=', DocumentStatus::Void->value))->sum('qty_base');
    }

    /** @param iterable<int|null> $lineIds @return list<int> */
    private function orderIdsFrom(iterable $lineIds): array
    {
        return SalesOrderLine::whereIn('id', collect($lineIds)->filter())->distinct()->pluck('sales_order_id')->all();
    }

    /** @param iterable<int|null> $lineIds @return list<int> */
    private function poIdsFrom(iterable $lineIds): array
    {
        return PurchaseOrderLine::whereIn('id', collect($lineIds)->filter())->distinct()->pluck('purchase_order_id')->all();
    }
}
