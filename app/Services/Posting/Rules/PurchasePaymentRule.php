<?php

namespace App\Services\Posting\Rules;

use App\Services\Posting\JournalDraft;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Pembayaran Pembelian (SRS 3.15, FR-PU-09): Dr Utang Usaha (nilai yang dilunasi),
 * Cr Kas/Bank, Cr Diskon Pembelian, Cr Utang PPh 23/4(2); biaya bank Dr Beban Bank.
 */
class PurchasePaymentRule extends Concerns
{
    public function build(Model $document, JournalDraft $draft): void
    {
        $vendor = $document->vendor;
        $partner = $this->partner('vendor', $vendor->id);
        $vendorPayable = $this->accounts->pick('accounts_payable', $vendor->payable_account_id);
        $cash = '0';

        foreach ($document->allocations()->with(['expenseEntry'])->get() as $alloc) {
            $settled = Money::add((string) $alloc->amount, (string) $alloc->discount_amount, (string) $alloc->pph_amount);
            $payable = $alloc->expense_entry_id ? $alloc->expenseEntry->payable_account_id : $vendorPayable;
            $draft->debit($payable, $settled, $partner);

            if (! Money::isZero((string) $alloc->discount_amount)) {
                $draft->credit($alloc->discount_account_id ?? $this->accounts->get('purchase_discount'), (string) $alloc->discount_amount);
            }
            if ($alloc->pph_tax_code_id && ! Money::isZero((string) $alloc->pph_amount)) {
                $draft->credit($this->taxAccount($alloc->pph_tax_code_id, 'purchase'), (string) $alloc->pph_amount, $partner);
            }
            $cash = Money::add($cash, (string) $alloc->amount);
        }

        $charge = (string) $document->bank_charge_amount;
        if (! Money::isZero($charge)) {
            $draft->debit($this->accounts->get('bank_charge'), $charge);
        }
        $draft->credit($document->bankAccount->account_id, Money::add($cash, $charge), ['memo' => $vendor->name]);
    }
}
