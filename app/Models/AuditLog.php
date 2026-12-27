<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One line of the audit log. Lines are added by App\Services\Audit and never changed or removed.
 *
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('The audit log cannot be changed.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<SignIn, $this> */
    public function signIn(): BelongsTo
    {
        return $this->belongsTo(SignIn::class);
    }

    /** @return array<string, mixed> */
    public function describe(): array
    {
        return [
            'id' => $this->id,
            'at' => $this->created_at->toIso8601String(),
            'user' => $this->user?->name,
            'event' => $this->event,
            'module' => $this->module,
            'subject' => $this->subject_label,
            'old' => $this->old_values,
            'new' => $this->new_values,
            'reason' => $this->reason,
            'ip' => $this->ip_address,
            'sign_in' => $this->sign_in_id,
            'device' => $this->signIn === null ? null : implode(', ', array_filter([$this->signIn->device, $this->signIn->platform, $this->signIn->browser])),
        ];
    }
}
