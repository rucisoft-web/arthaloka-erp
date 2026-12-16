<?php

namespace App\Enums;

/**
 * Status dokumen (FR-G-03). Label Accurate per jenis dokumen dipetakan di UI.
 */
enum DocumentStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Partial = 'partial';
    case Completed = 'completed';
    case Closed = 'closed';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::PendingApproval => 'Menunggu Persetujuan',
            self::Approved => 'Disetujui',
            self::Partial => 'Diproses Sebagian',
            self::Completed => 'Selesai',
            self::Closed => 'Ditutup',
            self::Void => 'Dibatalkan',
        };
    }
}
