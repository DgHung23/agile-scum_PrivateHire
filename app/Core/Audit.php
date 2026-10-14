<?php
declare(strict_types=1);

namespace App\Core;

/** M5: every action of staff, drivers and Admin is logged (who, what, when). */
final class Audit
{
    public static function log(string $action, string $entityType, ?int $entityId = null, ?string $reason = null, array $details = [], ?int $staffId = null): void
    {
        Database::insert('audit_logs', [
            'actor_staff_id' => $staffId ?? Auth::staffId(),
            'action'         => $action,
            'entity_type'    => $entityType,
            'entity_id'      => $entityId,
            'reason'         => $reason,
            'details'        => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
            'created_at'     => Clock::sql(),
        ]);
    }
}
