<?php

namespace App\Support\Tenancy;

/**
 * Data Usaha aktif untuk request/job ini (SRS 5.3 Tenancy).
 * Diisi oleh middleware dari sesi, atau oleh job antrean dari payload.
 */
class CurrentCompany
{
    private ?int $id = null;

    public function set(?int $companyId): void
    {
        $this->id = $companyId;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function has(): bool
    {
        return $this->id !== null;
    }

    /** Jalankan callback dalam konteks Data Usaha lain, lalu kembalikan konteks semula. */
    public function runAs(int $companyId, callable $callback): mixed
    {
        $previous = $this->id;
        $this->id = $companyId;
        try {
            return $callback();
        } finally {
            $this->id = $previous;
        }
    }
}
