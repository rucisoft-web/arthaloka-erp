<?php

namespace App\Services\Documents;

use App\Models\System\DocumentCharge;
use App\Services\Tax\TaxRateResolver;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Menghitung nilai baris dan ringkasan dokumen penjualan/pembelian (footer form: Sub Total,
 * Diskon, Pajak, Total) sehingga nilai yang dijurnal selalu sama dengan yang tampil.
 *
 * Per baris: bruto = qty x harga; diskon baris (persen bertingkat "10+5" atau nominal);
 * diskon faktur dialokasikan proporsional; bila harga termasuk pajak, DPP diekstrak dengan
 * tarif efektif. PPN = DPP x tarif efektif (12% x 11/12 = 11% mulai 2025).
 */
class DocumentCalculator
{
    public function __construct(private TaxRateResolver $rates) {}

    /** Isi qty_base = qty x rasio satuan untuk dokumen tanpa harga (pengiriman, penyesuaian). */
    public function normalizeQuantities(Model $document): void
    {
        foreach ($document->lines as $line) {
            $line->qty_base = Money::mul((string) $line->qty, (string) ($line->unit_ratio ?: '1'), 6);
            if ($line->isDirty()) {
                $line->save();
            }
        }
    }

    public function calculate(Model $document): void
    {
        $date = CarbonImmutable::parse($document->date);
        $inclusive = (bool) $document->tax_inclusive;
        $lines = $document->lines;

        $subtotal = '0';
        foreach ($lines as $line) {
            $line->qty_base = Money::mul((string) $line->qty, (string) ($line->unit_ratio ?: '1'), 6);
            $gross = Money::round(Money::mul((string) $line->qty, (string) $line->unit_price, 6), 2);
            if ($line->discount_percent) {
                $line->discount_amount = Money::sub($gross, $this->applyPercent($gross, $line->discount_percent));
            }
            $line->line_total = Money::sub($gross, (string) $line->discount_amount);
            $subtotal = Money::add($subtotal, (string) $line->line_total);
        }

        $headerDiscount = $document->discount_percent
            ? Money::sub($subtotal, $this->applyPercent($subtotal, $document->discount_percent))
            : (string) ($document->discount_amount ?? '0');

        $allocated = '0';
        $dpp = '0';
        $dppOther = '0';
        $tax = '0';
        $count = $lines->count();
        foreach ($lines->values() as $i => $line) {
            $share = $i === $count - 1
                ? Money::sub($headerDiscount, $allocated)
                : Money::round(Money::mul($headerDiscount, Money::div((string) $line->line_total, $subtotal, 10), 10), 2);
            $allocated = Money::add($allocated, $share);
            $net = Money::sub((string) $line->line_total, $share);

            $r = $this->rates->resolve($line->tax_code_id, $date);
            if ($inclusive && $line->tax_code_id) {
                $lineDpp = Money::round(bcdiv($net, bcadd('1', $r['effective'], 10), 10), 2);
                $lineTax = Money::sub($net, $lineDpp);
            } else {
                $lineDpp = $net;
                $lineTax = Money::round(bcmul($net, $r['effective'], 10), 2);
            }
            $line->dpp_amount = $lineDpp;
            $line->tax_amount = $lineTax;
            $line->save();

            $dpp = Money::add($dpp, $lineDpp);
            $dppOther = Money::add($dppOther, Money::round(Money::div(Money::mul($lineDpp, (string) $r['numerator'], 6), (string) $r['denominator'], 6), 2));
            $tax = Money::add($tax, $lineTax);
        }

        $charges = DocumentCharge::where('chargeable_type', $document->getMorphClass())
            ->where('chargeable_id', $document->getKey())->get();
        $chargesAmount = Money::sum($charges->pluck('amount'));
        $chargesTax = Money::sum($charges->pluck('tax_amount'));

        $document->forceFill([
            'subtotal' => $subtotal,
            'discount_amount' => $headerDiscount,
            'dpp_amount' => $dpp,
            'dpp_other_amount' => $dppOther,
            'tax_amount' => Money::add($tax, $chargesTax),
            'charges_amount' => $chargesAmount,
            'total' => Money::add($dpp, $tax, $chargesAmount, $chargesTax),
        ])->save();
        $document->setRelation('lines', $lines);
    }

    /** Terapkan diskon bertingkat, mis. "10+5" = 10% lalu 5% dari sisa. */
    public function applyPercent(string $amount, string $percents): string
    {
        foreach (preg_split('/\s*\+\s*/', trim($percents)) as $p) {
            if ($p === '' || ! is_numeric(str_replace(',', '.', $p))) {
                continue;
            }
            $p = str_replace(',', '.', $p);
            $amount = Money::round(Money::mul($amount, bcsub('1', bcdiv($p, '100', 10), 10), 10), 2);
        }

        return $amount;
    }
}
