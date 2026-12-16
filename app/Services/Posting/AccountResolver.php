<?php

namespace App\Services\Posting;

use App\Models\Ledger\AccountMapping;

/**
 * Akun default per fitur (FR-ST-13). Urutan prioritas di aturan jurnal (SRS 3.15):
 * akun di barang -> akun di pelanggan/pemasok -> akun default ini.
 */
class AccountResolver
{
    /** @var array<string, int> */
    private array $cache = [];

    public function get(string $key): int
    {
        return $this->cache[$key] ??= AccountMapping::where('key', $key)->value('account_id')
            ?? throw new PostingException("Akun default '{$key}' belum diatur di Preferensi.");
    }

    /** Ambil akun pertama yang terisi dari kandidat, lalu jatuh ke akun default. */
    public function pick(string $defaultKey, ?int ...$candidates): int
    {
        foreach ($candidates as $id) {
            if ($id) {
                return $id;
            }
        }

        return $this->get($defaultKey);
    }
}
