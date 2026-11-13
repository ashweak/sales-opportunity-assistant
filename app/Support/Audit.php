<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    public static function log(string $action, ?Model $subject = null, array $details = [], ?int $businessId = null): void
    {
        AuditLog::create([
            'business_id' => $businessId ?? Tenant::id() ?? ($subject->business_id ?? null),
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'details' => $details ?: null,
        ]);
    }
}
