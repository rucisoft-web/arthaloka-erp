<?php

namespace App\Models\Concerns;

use App\Services\Posting\JournalDraft;

/**
 * Implementasi Postable yang mendelegasikan aturan jurnal ke kelas di App\Services\Posting\Rules.
 * Model pemakai wajib mendefinisikan konstanta JOURNAL_RULE.
 */
trait PostsWithJournalRule
{
    public function buildJournal(JournalDraft $draft): void
    {
        app(static::JOURNAL_RULE)->build($this, $draft);
    }

    public function journalDescription(): ?string
    {
        return $this->notes ?: null;
    }
}
