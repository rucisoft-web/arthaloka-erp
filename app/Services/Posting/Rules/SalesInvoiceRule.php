<?php

namespace App\Services\Posting\Rules;

use App\Services\Posting\AccountResolver;
use App\Services\Posting\JournalDraft;
use App\Services\Tax\TaxRateResolver;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Faktur Penjualan (SRS 3.15, FR-SL-07):
 * Dr Piutang, Dr Diskon Penjualan, Dr HPP, Dr Uang Muka Penjualan (pemotongan);
 * Cr Penjualan, Cr PPN Keluaran, Cr Persediaan / Barang Terkirim, Cr Biaya Lainnya (mis. ongkir).
 */
class SalesInvoiceRule extends Concerns
{
    public function __construct(AccountResolver $accounts, private TaxRateResolver $rates)
    {
        parent::__construct($accounts);
    }

    public function build(Model $document, JournalDraft $draft): void
    {
        $customer = $document->customer;
        $partner = $this->partner('customer', $customer->id);
        $receivable = $this->accounts->pick('accounts_receivable', $customer->receivable_account_id);

        if ($document->is_opening_balance) {
            $draft->debit($receivable, (string) $document->total, $partner);
            $draft->credit($this->accounts->get('opening_balance_equity'), (string) $document->total);

            return;
        }

        $date = CarbonImmutable::parse($document->date);
        $deducted = '0';
        foreach ($document->downPayments()->with('salesDownPayment')->get() as $dp) {
            $draft->debit($this->accounts->pick('sales_down_payment', $customer->down_payment_account_id), (string) $dp->amount, $partner);
            if ($dp->salesDownPayment->tax_code_id && ! Money::isZero((string) $dp->tax_amount)) {
                $draft->debit($this->taxAccount($dp->salesDownPayment->tax_code_id, 'sales'), (string) $dp->tax_amount);
            }
            $deducted = Money::add($deducted, (string) $dp->amount, (string) $dp->tax_amount);
        }
        $draft->debit($receivable, Money::sub((string) $document->total, $deducted), $partner);

        foreach ($document->lines()->with('item')->get() as $line) {
            $item = $line->item;
            $dims = $this->lineDims($line);
            $revenueAccount = $line->account_id ?? $this->accounts->pick('sales', $item->sales_account_id, $customer->sales_account_id);

            $gross = Money::round(Money::mul((string) $line->qty, (string) $line->unit_price, 6), 2);
            if ($document->tax_inclusive && $line->tax_code_id) {
                $effective = $this->rates->resolve($line->tax_code_id, $date)['effective'];
                $gross = Money::round(bcdiv($gross, bcadd('1', $effective, 10), 10), 2);
            }
            $discount = Money::sub($gross, (string) $line->dpp_amount);

            if (Money::cmp($discount, '0') > 0) {
                $draft->credit($revenueAccount, $gross, $dims);
                $draft->debit($this->accounts->pick('sales_discount', $item->sales_discount_account_id, $customer->sales_discount_account_id), $discount, $dims);
            } else {
                $draft->credit($revenueAccount, (string) $line->dpp_amount, $dims);
            }

            if ($item->type === 'inventory' && ! Money::isZero((string) $line->cost_amount)) {
                $cogs = $this->accounts->pick('cogs', $item->cogs_account_id, $customer->cogs_account_id);
                $credit = $line->sales_delivery_line_id
                    ? $this->accounts->pick('delivered_not_invoiced', $item->delivered_goods_account_id)
                    : $this->accounts->pick('inventory', $item->inventory_account_id);
                $draft->debitBase($cogs, (string) $line->cost_amount, $dims);
                $draft->creditBase($credit, (string) $line->cost_amount, $dims);
            }
        }

        $taxes = $this->groupTax($document->lines->map(fn ($l) => [$l->tax_code_id, (string) $l->tax_amount]));
        foreach ($this->charges($document) as $charge) {
            $draft->credit($charge->account_id, (string) $charge->amount, ['memo' => $charge->memo]);
            if ($charge->tax_code_id && ! Money::isZero((string) $charge->tax_amount)) {
                $taxes[$charge->tax_code_id] = Money::add($taxes[$charge->tax_code_id] ?? '0', (string) $charge->tax_amount);
            }
        }
        foreach ($taxes as $codeId => $amount) {
            $draft->credit($this->taxAccount($codeId, 'sales'), $amount);
        }
    }
}
