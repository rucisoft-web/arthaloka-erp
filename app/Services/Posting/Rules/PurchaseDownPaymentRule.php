<?php

namespace App\Services\Posting\Rules;

use App\Services\Posting\JournalDraft;
use Illuminate\Database\Eloquent\Model;

/**
 * Uang Muka Pembelian: Dr Uang Muka Pembelian, Dr PPN Masukan, Cr Utang Usaha (FR-PU-06).
 */
class PurchaseDownPaymentRule extends Concerns
{
    public function build(Model $document, JournalDraft $draft): void
    {
        $vendor = $document->vendor;
        $partner = $this->partner('vendor', $vendor->id);

        $draft->debit($this->accounts->pick('purchase_down_payment', $vendor->down_payment_account_id), (string) $document->dpp_amount, $partner);
        if ($document->tax_code_id) {
            $draft->debit($this->taxAccount($document->tax_code_id, 'purchase'), (string) $document->tax_amount);
        }
        $draft->credit($this->accounts->pick('accounts_payable', $vendor->payable_account_id), (string) $document->total, $partner);
    }
}
