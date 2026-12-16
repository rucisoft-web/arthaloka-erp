<?php

namespace App\Services\Posting\Rules;

use App\Services\Posting\JournalDraft;
use Illuminate\Database\Eloquent\Model;

/**
 * Aturan jurnal otomatis satu jenis dokumen (SRS 3.15).
 */
interface JournalRule
{
    public function build(Model $document, JournalDraft $draft): void;
}
