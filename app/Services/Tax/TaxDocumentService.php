<?php

namespace App\Services\Tax;

use App\Models\Core\Company;
use App\Models\Purchase\PurchaseDownPayment;
use App\Models\Purchase\PurchaseInvoice;
use App\Models\Purchase\PurchasePayment;
use App\Models\Sales\SalesDownPayment;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesReceipt;
use App\Models\Tax\TaxCode;
use App\Models\Tax\TaxInvoice;
use App\Models\Tax\WithholdingSlip;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Membentuk catatan pelaporan pajak dari dokumen yang diposting (FR-TX-04..06):
 * faktur pajak keluaran/masukan dan bukti potong PPh, dikelompokkan per masa untuk ekspor Coretax.
 * Data lawan transaksi disalin saat posting agar XML tidak berubah bila master berubah.
 */
class TaxDocumentService
{
    public function sync(Model $document): void
    {
        match (true) {
            $document instanceof SalesInvoice, $document instanceof SalesDownPayment => $this->syncOutput($document),
            $document instanceof PurchaseInvoice, $document instanceof PurchaseDownPayment => $this->syncInput($document),
            $document instanceof PurchasePayment => $this->syncWithholdings($document, 'withheld_by_us', 'vendor'),
            $document instanceof SalesReceipt => $this->syncWithholdings($document, 'withheld_from_us', 'customer'),
            default => null,
        };
    }

    /** Batalkan catatan pajak dokumen; yang belum diekspor dihapus, yang sudah diekspor ditandai batal. */
    public function cancel(Model $document): void
    {
        foreach ([TaxInvoice::class, WithholdingSlip::class] as $class) {
            $rows = $class::where('source_type', $document->getMorphClass())->where('source_id', $document->getKey());
            (clone $rows)->where('status', 'draft')->delete();
            $rows->update(['status' => 'cancelled']);
        }
    }

    private function syncOutput(SalesInvoice|SalesDownPayment $doc): void
    {
        $company = Company::findOrFail($doc->company_id);
        $isFakturPajak = $doc instanceof SalesDownPayment || $doc->tax_transaction_type === 'faktur_pajak';
        if (! $company->is_pkp || ! $isFakturPajak || Money::isZero((string) $doc->tax_amount) || ($doc instanceof SalesInvoice && $doc->is_opening_balance)) {
            $this->cancel($doc);

            return;
        }

        $dpp = (string) $doc->dpp_amount;
        $dppOther = (string) $doc->dpp_other_amount;
        $ppn = (string) $doc->tax_amount;
        if ($doc instanceof SalesInvoice) {
            $dpDpp = Money::sum($doc->downPayments->pluck('amount'));
            $dpTax = Money::sum($doc->downPayments->pluck('tax_amount'));
            if (! Money::isZero($dpDpp)) {
                $ratio = Money::div(Money::sub($dpp, $dpDpp), $dpp, 10);
                $dppOther = Money::round(Money::mul($dppOther, $ratio, 6), 2);
                $dpp = Money::sub($dpp, $dpDpp);
                $ppn = Money::sub($ppn, $dpTax);
            }
        }

        $customer = $doc->customer;
        $date = CarbonImmutable::parse($doc->tax_invoice_date ?? $doc->date);
        $this->upsertTaxInvoice($doc, 'output', [
            'partner_type' => 'customer',
            'partner_id' => $customer->id,
            'tax_invoice_number' => $doc->tax_invoice_number,
            'tax_invoice_date' => $date,
            'period_year' => $date->year,
            'period_month' => $date->month,
            'transaction_code' => $doc->tax_transaction_code ?? $customer->tax_transaction_code ?? '04',
            'additional_info' => $doc instanceof SalesInvoice ? $doc->tax_additional_info : null,
            'counterparty_id_type' => $customer->tax_id_type,
            'counterparty_tax_id' => $customer->tax_id_number,
            'counterparty_nitku' => $customer->nitku,
            'counterparty_name' => $customer->tax_name ?: $customer->name,
            'counterparty_address' => $customer->tax_address,
            'dpp_amount' => $dpp,
            'dpp_other_amount' => $dppOther,
            'ppn_amount' => $ppn,
            'ppnbm_amount' => $doc instanceof SalesInvoice ? (string) $doc->luxury_tax_amount : '0',
        ]);
    }

    private function syncInput(PurchaseInvoice|PurchaseDownPayment $doc): void
    {
        if (Money::isZero((string) $doc->tax_amount) || ($doc instanceof PurchaseInvoice && $doc->is_opening_balance)) {
            $this->cancel($doc);

            return;
        }
        $vendor = $doc->vendor;
        $date = CarbonImmutable::parse($doc->tax_invoice_date ?? $doc->date);
        $type = $doc instanceof PurchaseInvoice ? $doc->tax_transaction_type : 'faktur_pajak';
        $this->upsertTaxInvoice($doc, 'input', [
            'partner_type' => 'vendor',
            'partner_id' => $vendor->id,
            'tax_invoice_number' => $doc->tax_invoice_number,
            'tax_invoice_date' => $date,
            'period_year' => $date->year,
            'period_month' => $date->month,
            'transaction_code' => $doc instanceof PurchaseInvoice ? $doc->tax_transaction_code : null,
            'counterparty_id_type' => $vendor->tax_id_type,
            'counterparty_tax_id' => $vendor->tax_id_number,
            'counterparty_nitku' => $vendor->nitku,
            'counterparty_name' => $vendor->tax_name ?: $vendor->name,
            'counterparty_address' => $vendor->tax_address,
            'dpp_amount' => (string) $doc->dpp_amount,
            'dpp_other_amount' => $doc instanceof PurchaseInvoice ? (string) $doc->dpp_other_amount : (string) $doc->dpp_amount,
            'ppn_amount' => (string) $doc->tax_amount,
            'is_creditable' => $type !== 'tidak_dikreditkan',
            'credit_period_year' => $date->year,
            'credit_period_month' => $date->month,
        ]);
    }

    /** @param array<string, mixed> $attrs */
    private function upsertTaxInvoice(Model $doc, string $direction, array $attrs): void
    {
        $existing = TaxInvoice::where('source_type', $doc->getMorphClass())->where('source_id', $doc->getKey())
            ->where('direction', $direction)->where('status', '!=', 'cancelled')->first();
        if ($existing && $existing->status !== 'draft') {
            return;
        }
        ($existing ?? new TaxInvoice)->fill($attrs + [
            'company_id' => $doc->company_id,
            'branch_id' => $doc->branch_id,
            'direction' => $direction,
            'kind' => 'normal',
            'source_type' => $doc->getMorphClass(),
            'source_id' => $doc->getKey(),
            'status' => 'draft',
        ])->save();
    }

    private function syncWithholdings(PurchasePayment|SalesReceipt $doc, string $direction, string $partnerType): void
    {
        WithholdingSlip::where('source_type', $doc->getMorphClass())->where('source_id', $doc->getKey())->where('status', 'draft')->delete();

        $partner = $partnerType === 'vendor' ? $doc->vendor : $doc->customer;
        $date = CarbonImmutable::parse($doc->date);
        foreach ($doc->allocations as $alloc) {
            if (! $alloc->pph_tax_code_id || Money::isZero((string) $alloc->pph_amount)) {
                continue;
            }
            $code = TaxCode::findOrFail($alloc->pph_tax_code_id);
            $invoice = $partnerType === 'vendor' ? $alloc->purchaseInvoice : $alloc->salesInvoice;
            $base = $alloc->getAttributes()['pph_base_amount'] ?? null;
            if (! $base || Money::isZero((string) $base)) {
                $base = Money::round(Money::div(Money::mul((string) $alloc->pph_amount, '100', 6), (string) $code->rate, 6), 2);
            }
            WithholdingSlip::create([
                'company_id' => $doc->company_id,
                'branch_id' => $doc->branch_id,
                'direction' => $direction,
                'tax_code_id' => $code->id,
                'tax_object_code' => $code->tax_object_code,
                'number' => $partnerType === 'customer' ? $alloc->withholding_slip_number : null,
                'date' => $date,
                'period_year' => $date->year,
                'period_month' => $date->month,
                'source_type' => $doc->getMorphClass(),
                'source_id' => $doc->getKey(),
                'partner_type' => $partnerType,
                'partner_id' => $partner->id,
                'counterparty_id_type' => $partner->tax_id_type,
                'counterparty_tax_id' => $partner->tax_id_number,
                'counterparty_nitku' => $partner->nitku,
                'counterparty_name' => $partner->tax_name ?: $partner->name,
                'reference_document' => $partnerType === 'vendor' ? ($invoice?->vendor_invoice_number ?? $invoice?->number) : $invoice?->number,
                'base_amount' => $base,
                'rate' => (string) $code->rate,
                'tax_amount' => (string) $alloc->pph_amount,
                'status' => 'draft',
            ]);
        }
    }
}
