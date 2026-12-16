<?php

namespace App\Services\Posting\Rules;

use App\Services\Posting\JournalDraft;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Penerimaan Penjualan (SRS 3.15, FR-SL-08): Dr Kas/Bank, Dr Diskon Pembayaran, Dr PPh 23 Dibayar di Muka,
 * Dr Beban Bank; Cr Piutang sebesar nilai faktur yang dilunasi.
 */
class SalesReceiptRule extends Concerns
{
    public function build(Model $document, JournalDraft $draft): void
    {
        $customer = $document->customer;
        $partner = $this->partner('customer', $customer->id);
        $receivable = $this->accounts->pick('accounts_receivable', $customer->receivable_account_id);
        $cash = '0';

        foreach ($document->allocations as $alloc) {
            $settled = Money::add((string) $alloc->amount, (string) $alloc->discount_amount, (string) $alloc->pph_amount);
            $draft->credit($receivable, $settled, $partner);

            if (! Money::isZero((string) $alloc->discount_amount)) {
                $draft->debit($alloc->discount_account_id ?? $this->accounts->get('sales_discount'), (string) $alloc->discount_amount);
            }
            if ($alloc->pph_tax_code_id && ! Money::isZero((string) $alloc->pph_amount)) {
                $draft->debit($this->taxAccount($alloc->pph_tax_code_id, 'sales'), (string) $alloc->pph_amount, $partner);
            }
            $cash = Money::add($cash, (string) $alloc->amount);
        }

        $charge = (string) $document->bank_charge_amount;
        if (! Money::isZero($charge)) {
            $draft->debit($this->accounts->get('bank_charge'), $charge);
        }
        $draft->debit($document->bankAccount->account_id, Money::sub($cash, $charge), ['memo' => $customer->name]);
    }
}
