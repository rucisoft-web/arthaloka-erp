<?php

namespace App\Services\Posting\Contracts;

use App\Services\Posting\JournalDraft;

/**
 * Dokumen yang menghasilkan jurnal. Model wajib punya kolom: company_id, branch_id, number, date,
 * journal_entry_id, posted_at (lihat makro documentHeader).
 */
interface Postable
{
    /** Isi draf jurnal sesuai aturan SRS 3.15. Jangan menulis ke database di sini. */
    public function buildJournal(JournalDraft $draft): void;

    /** Keterangan jurnal (opsional). */
    public function journalDescription(): ?string;
}
