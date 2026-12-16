<?php

namespace App\Services\Audit;

use App\Models\Core\AuditLog;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Menulis audit_logs (FR-G-11, SRS 6.2). Log hanya ditambah, tidak pernah diubah.
 */
class AuditLogger
{
    public function __construct(private CurrentCompany $company) {}

    public function log(string $event, ?Model $subject = null, ?array $old = null, ?array $new = null, ?string $module = null): void
    {
        $request = app()->runningInConsole() ? null : request();

        AuditLog::query()->create([
            'company_id' => $subject?->getAttribute('company_id') ?? $this->company->id(),
            'user_id' => auth()->id(),
            'event' => $event,
            'module' => $module,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'document_number' => $subject?->getAttribute('number'),
            'old_values' => $old,
            'new_values' => $new,
            'ip' => $request?->ip(),
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }
}
