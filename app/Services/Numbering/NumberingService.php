<?php

namespace App\Services\Numbering;

use App\Models\Core\Branch;
use App\Models\Core\NumberFormat;
use App\Models\Core\NumberSequence;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Nomor dokumen otomatis per jenis & cabang (FR-G-01, FR-ST-03).
 * Counter diambil dengan SELECT ... FOR UPDATE agar tidak ganda (SRS 5.3, NFR-04).
 *
 * Token pola: {YYYY} {YY} {MM} {DD} {BRANCH} {SEQ:n}
 */
class NumberingService
{
    public function next(string $documentType, DateTimeInterface $date, ?int $branchId = null, ?int $formatId = null, ?string $scopeType = null, ?int $scopeId = null): string
    {
        $format = $formatId
            ? NumberFormat::findOrFail($formatId)
            : $this->resolveFormat($documentType, $branchId, $scopeType, $scopeId);

        $periodKey = match ($format->reset_period) {
            'monthly' => $date->format('Ym'),
            'yearly' => $date->format('Y'),
            default => '-',
        };

        $seq = DB::transaction(function () use ($format, $periodKey) {
            $row = NumberSequence::where('number_format_id', $format->id)
                ->where('period_key', $periodKey)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                // insertOrIgnore lalu kunci ulang: aman bila dua proses membuat periode baru bersamaan.
                NumberSequence::query()->insertOrIgnore([
                    'company_id' => $format->company_id,
                    'number_format_id' => $format->id,
                    'period_key' => $periodKey,
                    'last_number' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $row = NumberSequence::where('number_format_id', $format->id)
                    ->where('period_key', $periodKey)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $row->increment('last_number');

            return $row->last_number;
        });

        return $this->render($format->pattern, $date, $seq, $branchId);
    }

    public function render(string $pattern, DateTimeInterface $date, int $seq, ?int $branchId = null): string
    {
        $branchCode = $branchId ? (Branch::whereKey($branchId)->value('code') ?? '') : '';

        $out = strtr($pattern, [
            '{YYYY}' => $date->format('Y'),
            '{YY}' => $date->format('y'),
            '{MM}' => $date->format('m'),
            '{DD}' => $date->format('d'),
            '{BRANCH}' => $branchCode,
        ]);

        return preg_replace_callback('/\{SEQ(?::(\d+))?\}/', fn ($m) => str_pad((string) $seq, (int) ($m[1] ?? 5), '0', STR_PAD_LEFT), $out);
    }

    private function resolveFormat(string $documentType, ?int $branchId, ?string $scopeType, ?int $scopeId): NumberFormat
    {
        $query = NumberFormat::where('document_type', $documentType)->where('is_default', true);

        if ($scopeType) {
            $scoped = (clone $query)->where('scope_type', $scopeType)->where('scope_id', $scopeId)->first();
            if ($scoped) {
                return $scoped;
            }
        }

        $format = (clone $query)->whereNull('scope_type')->where('branch_id', $branchId)->first()
            ?? (clone $query)->whereNull('scope_type')->whereNull('branch_id')->first();

        if (! $format) {
            throw new RuntimeException("Pola penomoran untuk {$documentType} belum diatur.");
        }

        return $format;
    }
}
