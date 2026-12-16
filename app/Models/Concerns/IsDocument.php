<?php

namespace App\Models\Concerns;

use App\Enums\DocumentStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * Perilaku bersama header dokumen transaksi (FR-G-01..03).
 */
trait IsDocument
{
    public function initializeIsDocument(): void
    {
        $this->mergeCasts(['status' => DocumentStatus::class]);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', DocumentStatus::Void->value);
    }

    public function isPosted(): bool
    {
        return $this->posted_at !== null;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [DocumentStatus::Draft, DocumentStatus::PendingApproval], true)
            || ! $this->isPosted();
    }
}
