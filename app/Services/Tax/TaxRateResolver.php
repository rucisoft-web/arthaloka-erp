<?php

namespace App\Services\Tax;

use App\Models\Tax\TaxCode;
use App\Models\Tax\TaxRate;
use DateTimeInterface;

/**
 * Tarif pajak yang berlaku pada tanggal transaksi (FR-TX-01), termasuk DPP nilai lain 11/12.
 */
class TaxRateResolver
{
    /** @var array<string, array{rate:string, numerator:int, denominator:int, effective:string}> */
    private array $cache = [];

    /**
     * @return array{rate:string, numerator:int, denominator:int, effective:string}
     *                                                                              effective = tarif efektif atas harga jual (pecahan, mis. 0.11)
     */
    public function resolve(?int $taxCodeId, DateTimeInterface $date): array
    {
        if (! $taxCodeId) {
            return ['rate' => '0', 'numerator' => 1, 'denominator' => 1, 'effective' => '0'];
        }

        return $this->cache[$taxCodeId.'@'.$date->format('Y-m-d')] ??= $this->lookup($taxCodeId, $date);
    }

    /** @return array{rate:string, numerator:int, denominator:int, effective:string} */
    private function lookup(int $taxCodeId, DateTimeInterface $date): array
    {
        $row = TaxRate::where('tax_code_id', $taxCodeId)
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->orderByDesc('effective_from')
            ->first();

        $rate = $row ? (string) $row->rate : (string) TaxCode::whereKey($taxCodeId)->value('rate');
        $num = $row?->dpp_numerator ?? 1;
        $den = $row?->dpp_denominator ?? 1;

        return [
            'rate' => $rate,
            'numerator' => $num,
            'denominator' => $den,
            'effective' => bcdiv(bcmul($rate, (string) $num, 10), bcmul('100', (string) $den, 10), 10),
        ];
    }
}
