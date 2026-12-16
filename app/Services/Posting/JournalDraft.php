<?php

namespace App\Services\Posting;

use App\Support\Money;

/**
 * Kumpulan baris jurnal sebelum disimpan. Nilai debit/kredit dalam mata uang dasar (IDR);
 * amount_fc menyimpan nilai valas bertanda.
 */
class JournalDraft
{
    /** @var array<int, array<string, mixed>> */
    private array $lines = [];

    public function __construct(
        public readonly string $currencyCode = 'IDR',
        public readonly string $exchangeRate = '1',
        public readonly array $defaults = [],
    ) {}

    /**
     * @param  string  $amountFc  nilai dalam mata uang dokumen
     * @param  array<string, mixed>  $attrs  branch_id, department_id, project_id, partner_type, partner_id, memo, source_line_type, source_line_id
     */
    public function debit(int $accountId, string $amountFc, array $attrs = []): static
    {
        return $this->add($accountId, $amountFc, 'D', $attrs);
    }

    public function credit(int $accountId, string $amountFc, array $attrs = []): static
    {
        return $this->add($accountId, $amountFc, 'K', $attrs);
    }

    /**
     * Baris yang nilainya sudah dalam mata uang dasar (mis. HPP dari kartu stok).
     *
     * @param  array<string, mixed>  $attrs
     */
    public function debitBase(int $accountId, string $amount, array $attrs = []): static
    {
        return $this->add($accountId, $amount, 'D', $attrs, true);
    }

    /** @param array<string, mixed> $attrs */
    public function creditBase(int $accountId, string $amount, array $attrs = []): static
    {
        return $this->add($accountId, $amount, 'K', $attrs, true);
    }

    /** @param array<string, mixed> $attrs */
    private function add(int $accountId, string $amountFc, string $side, array $attrs, bool $isBase = false): static
    {
        if (Money::isZero($amountFc)) {
            return $this;
        }
        // Nilai negatif dibalik sisinya agar debit/kredit selalu positif.
        if (Money::cmp($amountFc, '0') < 0) {
            $amountFc = Money::sub('0', $amountFc);
            $side = $side === 'D' ? 'K' : 'D';
        }
        $base = $isBase ? Money::round($amountFc, 4) : Money::round(Money::mul($amountFc, $this->exchangeRate, 6), 4);
        $fc = $isBase ? $base : $amountFc;

        $this->lines[] = array_merge($this->defaults, $attrs, [
            'account_id' => $accountId,
            'debit' => $side === 'D' ? $base : '0',
            'credit' => $side === 'K' ? $base : '0',
            'currency_code' => $isBase ? 'IDR' : $this->currencyCode,
            'exchange_rate' => $isBase ? '1' : $this->exchangeRate,
            'amount_fc' => $side === 'D' ? $fc : Money::sub('0', $fc),
        ]);

        return $this;
    }

    /** @return array<int, array<string, mixed>> */
    public function lines(): array
    {
        return $this->lines;
    }

    public function totalDebit(): string
    {
        return Money::add(...array_column($this->lines, 'debit') ?: ['0']);
    }

    public function totalCredit(): string
    {
        return Money::add(...array_column($this->lines, 'credit') ?: ['0']);
    }

    public function isBalanced(): bool
    {
        return Money::cmp($this->totalDebit(), $this->totalCredit()) === 0;
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }
}
