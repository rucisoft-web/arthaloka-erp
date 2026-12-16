<?php

namespace App\Services\Posting;

use App\Enums\DocumentStatus;
use App\Models\Core\Company;
use App\Models\Ledger\Account;
use App\Models\Ledger\FiscalPeriod;
use App\Models\Ledger\JournalEntry;
use App\Models\Ledger\JournalLine;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberingService;
use App\Services\Posting\Contracts\Postable;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Satu-satunya jalur menulis jurnal (SRS 5.3, FR-G-05).
 *
 * - post():  membuat jurnal dari dokumen. Bila dokumen sudah punya jurnal (diedit), jurnal lama
 *            diganti dalam transaksi yang sama dan isi lamanya dicatat di audit_logs.
 * - void():  membatalkan dokumen dengan jurnal balik (is_reversal), jurnal asli tetap ada (SRS 2.5).
 *
 * Penjaga: Tanggal Kunci (FR-G-06), periode tertutup (FR-CO-12), akun induk/nonaktif (FR-GL-01),
 * debit = kredit (FR-GL-04, NFR-04).
 */
class PostingService
{
    public function __construct(
        private NumberingService $numbering,
        private AuditLogger $audit,
    ) {}

    public function post(Model&Postable $document): JournalEntry
    {
        return DB::transaction(function () use ($document) {
            $date = CarbonImmutable::parse($document->getAttribute('date'));
            $this->guardDate($document->getAttribute('company_id'), $date);

            // Tidak semua dokumen punya kolom mata uang/dimensi (mis. Pengiriman Barang), jadi baca atribut mentah.
            $attributes = $document->getAttributes();
            $draft = new JournalDraft(
                currencyCode: $attributes['currency_code'] ?? 'IDR',
                exchangeRate: (string) ($attributes['exchange_rate'] ?? '1'),
                defaults: array_filter([
                    'branch_id' => $attributes['branch_id'] ?? null,
                    'department_id' => $attributes['department_id'] ?? null,
                    'project_id' => $attributes['project_id'] ?? null,
                ]),
            );
            $document->buildJournal($draft);
            $this->guardDraft($draft);

            $old = null;
            if ($existingId = $document->getAttribute('journal_entry_id')) {
                $existing = JournalEntry::with('lines')->findOrFail($existingId);
                $this->guardDate($existing->company_id, CarbonImmutable::parse($existing->date));
                $old = $existing->lines->map->only(['account_id', 'debit', 'credit', 'memo'])->all();
                $number = $existing->number;
                $existing->lines()->delete();
                $existing->delete();
            }

            $entry = JournalEntry::create([
                'company_id' => $document->getAttribute('company_id'),
                'branch_id' => $document->getAttribute('branch_id'),
                'number' => $number ?? $this->numbering->next('journal_entry', $date, $document->getAttribute('branch_id')),
                'date' => $date,
                'fiscal_period_id' => $this->periodFor($document->getAttribute('company_id'), $date)?->id,
                'source_type' => $document->getMorphClass(),
                'source_id' => $document->getKey(),
                'source_number' => $document->getAttribute('number'),
                'description' => $document->journalDescription(),
                'total_debit' => $draft->totalDebit(),
                'total_credit' => $draft->totalCredit(),
                'created_by' => auth()->id(),
            ]);
            $this->writeLines($entry, $draft);

            $document->forceFill([
                'journal_entry_id' => $entry->id,
                'posted_at' => $document->getAttribute('posted_at') ?? now(),
            ])->save();

            $this->audit->log($old ? 'reposted' : 'posted', $document,
                $old ? ['journal_lines' => $old] : null,
                ['journal_entry' => $entry->number, 'total' => $entry->total_debit], 'ledger');

            return $entry;
        });
    }

    public function void(Model&Postable $document, string $reason, ?DateTimeInterface $voidDate = null): ?JournalEntry
    {
        return DB::transaction(function () use ($document, $reason, $voidDate) {
            $reversal = null;
            if ($entryId = $document->getAttribute('journal_entry_id')) {
                $original = JournalEntry::with('lines')->findOrFail($entryId);
                $date = CarbonImmutable::parse($voidDate ?? $original->date);
                $this->guardDate($original->company_id, $date);

                $reversal = JournalEntry::create([
                    'company_id' => $original->company_id,
                    'branch_id' => $original->branch_id,
                    'number' => $this->numbering->next('journal_entry', $date, $original->branch_id),
                    'date' => $date,
                    'fiscal_period_id' => $this->periodFor($original->company_id, $date)?->id,
                    'source_type' => $original->source_type,
                    'source_id' => $original->source_id,
                    'source_number' => $original->source_number,
                    'description' => 'Pembatalan '.$original->source_number.': '.$reason,
                    'total_debit' => $original->total_credit,
                    'total_credit' => $original->total_debit,
                    'is_reversal' => true,
                    'reversed_entry_id' => $original->id,
                    'created_by' => auth()->id(),
                ]);
                foreach ($original->lines as $line) {
                    $copy = $line->replicate(['id', 'journal_entry_id']);
                    $copy->fill([
                        'journal_entry_id' => $reversal->id,
                        'date' => $date,
                        'debit' => $line->credit,
                        'credit' => $line->debit,
                        'amount_fc' => bcsub('0', (string) $line->amount_fc, 4),
                    ])->save();
                }
            }

            $document->forceFill([
                'status' => DocumentStatus::Void,
                'voided_at' => now(),
                'voided_by' => auth()->id(),
                'void_reason' => $reason,
            ])->save();

            $this->audit->log('voided', $document, null, ['reason' => $reason, 'reversal' => $reversal?->number], 'ledger');

            return $reversal;
        });
    }

    private function writeLines(JournalEntry $entry, JournalDraft $draft): void
    {
        $no = 0;
        foreach ($draft->lines() as $line) {
            JournalLine::create($line + [
                'company_id' => $entry->company_id,
                'journal_entry_id' => $entry->id,
                'line_no' => ++$no,
                'date' => $entry->date,
            ]);
        }
    }

    private function guardDraft(JournalDraft $draft): void
    {
        if ($draft->isEmpty()) {
            throw new PostingException('Dokumen tidak menghasilkan baris jurnal.');
        }
        if (! $draft->isBalanced()) {
            throw new PostingException("Jurnal tidak seimbang: debit {$draft->totalDebit()} ≠ kredit {$draft->totalCredit()}.");
        }
        $ids = array_unique(array_column($draft->lines(), 'account_id'));
        $bad = Account::whereKey($ids)->where(fn ($q) => $q->where('is_header', true)->orWhere('is_active', false))->pluck('code');
        if (count($ids) !== Account::whereKey($ids)->count()) {
            throw new PostingException('Ada akun yang tidak ditemukan di Data Usaha ini.');
        }
        if ($bad->isNotEmpty()) {
            throw new PostingException('Akun induk atau nonaktif tidak dapat diposting: '.$bad->implode(', '));
        }
    }

    private function guardDate(int $companyId, CarbonImmutable $date): void
    {
        $lockDate = Company::whereKey($companyId)->value('lock_date');
        if ($lockDate && $date->lte(CarbonImmutable::parse($lockDate)) && ! Gate::allows('posting.bypass-lock-date')) {
            throw new PostingException('Tanggal transaksi '.$date->format('d/m/Y').' berada sebelum Tanggal Kunci '.CarbonImmutable::parse($lockDate)->format('d/m/Y').'.');
        }
        if ($this->periodFor($companyId, $date)?->status === 'closed') {
            throw new PostingException('Periode '.$date->format('m/Y').' sudah ditutup.');
        }
    }

    private function periodFor(int $companyId, DateTimeInterface $date): ?FiscalPeriod
    {
        return FiscalPeriod::where('company_id', $companyId)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->first();
    }
}
