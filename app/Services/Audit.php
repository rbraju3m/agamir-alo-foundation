<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/** Writes the audit log, which also tells the people who should hear of it. Call it inside the database transaction that saves the change. */
class Audit
{
    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function write(
        string $event,
        string $module,
        ?Model $subject = null,
        ?string $label = null,
        ?array $old = null,
        ?array $new = null,
        ?string $reason = null,
        ?int $userId = null,
    ): AuditLog {
        $by = $userId ?? Auth::id();

        $log = AuditLog::create([
            'user_id' => $by,
            'sign_in_id' => SignIns::currentId($by === null ? null : (int) $by),
            'event' => $event,
            'module' => $module,
            'subject_type' => $subject === null ? null : class_basename($subject),
            'subject_id' => $subject?->getKey(),
            'subject_label' => $label,
            'old_values' => $old,
            'new_values' => $new,
            'reason' => $reason,
            'ip_address' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : Request::ip(),
        ]);

        if ($subject !== null) {
            app(Notices::class)->hear($log, $subject);
        }

        return $log;
    }
}
