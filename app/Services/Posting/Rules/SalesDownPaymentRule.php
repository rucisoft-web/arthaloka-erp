<?php

namespace App\Services\Posting\Rules;

use App\Services\Posting\JournalDraft;
use Illuminate\Database\Eloquent\Model;

/**
 * Uang Muka Penjualan: Dr Piutang, Cr Uang Muka Penjualan, Cr PPN Keluaran (SRS 3.15, FR-SL-05).
 */
class SalesDownPaymentRule extends Concerns
{
    public function build(Model $document, JournalDraft $draft): void
    {
        $customer = $document->customer;
        $partner = $this->partner('customer', $customer->id);

        $draft->debit($this->accounts->pick('accounts_receivable', $customer->receivable_account_id), (string) $document->total, $partner);
        $draft->credit($this->accounts->pick('sales_down_payment', $customer->down_payment_account_id), (string) $document->dpp_amount, $partner);
        if ($document->tax_code_id) {
            $draft->credit($this->taxAccount($document->tax_code_id, 'sales'), (string) $document->tax_amount);
        }
    }
}
