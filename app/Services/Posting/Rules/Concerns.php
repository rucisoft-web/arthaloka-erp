<?php

namespace App\Services\Posting\Rules;

use App\Models\System\DocumentCharge;
use App\Models\Tax\TaxCode;
use App\Services\Posting\AccountResolver;
use App\Services\Posting\PostingException;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Bantuan bersama untuk aturan jurnal.
 */
abstract class Concerns implements JournalRule
{
    public function __construct(protected AccountResolver $accounts) {}

    /** @return Collection<int, DocumentCharge> */
    protected function charges(Model $document): Collection
    {
        return DocumentCharge::where('chargeable_type', $document->getMorphClass())
            ->where('chargeable_id', $document->getKey())
            ->orderBy('line_no')
            ->get();
    }

    /**
     * Jumlahkan pajak per kode pajak.
     *
     * @param  iterable<array{0:int|null,1:string}>  $pairs  [tax_code_id, amount]
     * @return array<int, string>
     */
    protected function groupTax(iterable $pairs): array
    {
        $out = [];
        foreach ($pairs as [$codeId, $amount]) {
            if ($codeId && ! Money::isZero((string) $amount)) {
                $out[$codeId] = Money::add($out[$codeId] ?? '0', (string) $amount);
            }
        }

        return $out;
    }

    protected function taxAccount(int $taxCodeId, string $side): int
    {
        $code = TaxCode::findOrFail($taxCodeId);
        $id = $side === 'sales' ? $code->sales_account_id : $code->purchase_account_id;

        return $id ?? throw new PostingException("Akun pajak {$side} untuk kode {$code->code} belum diatur.");
    }

    /** @return array<string, mixed> */
    protected function lineDims(Model $line): array
    {
        return array_filter([
            'department_id' => $line->department_id,
            'project_id' => $line->project_id,
            'source_line_type' => $line->getMorphClass(),
            'source_line_id' => $line->getKey(),
        ]);
    }

    /** @return array{partner_type:string, partner_id:int} */
    protected function partner(string $type, int $id): array
    {
        return ['partner_type' => $type, 'partner_id' => $id];
    }
}
