<?php

namespace App\Models;

use App\Enums\BuiltInRole;
use App\Models\Concerns\LogsChanges;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use LogicException;
use Spatie\Permission\Traits\HasRoles;

/** Someone who can sign in. Members of the foundation are kept separately. */
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsChanges, Notifiable;

    protected $fillable = ['name', 'email', 'mobile', 'member_id', 'photo_path', 'password', 'locale', 'is_active', 'must_change_password'];

    protected $hidden = ['password', 'remember_token'];

    /** @var array<string, mixed> */
    protected $attributes = ['locale' => 'bn', 'is_active' => true, 'must_change_password' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean', 'must_change_password' => 'boolean'];
    }

    /** The last guard for the owner's account, if some code forgets to ask Access. */
    protected static function booted(): void
    {
        static::updating(function (self $user): void {
            if (self::isOwnerEmail($user->getRawOriginal('email')) && ($user->isDirty('email') || ! $user->is_active)) {
                throw new LogicException("The owner's account keeps its email and stays active.");
            }
        });
        static::deleting(function (self $user): void {
            if ($user->isOwner()) {
                throw new LogicException("The owner's account cannot be deleted.");
            }
        });
    }

    private static function isOwnerEmail(?string $email): bool
    {
        return $email !== null && mb_strtolower($email) === config('foundation.owner_email');
    }

    /** The owner of the software, named in config/foundation.php. */
    public function isOwner(): bool
    {
        return self::isOwnerEmail($this->email);
    }

    /** Find the account for what was typed on the sign-in page: an email address or a mobile number. */
    public static function findForSignIn(string $login): ?self
    {
        return $login === '' ? null : static::query()->where('email', $login)->orWhere('mobile', $login)->first();
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** Their own photo, or else the one of the member they are linked to (rule U9). */
    public function shownPhotoPath(): ?string
    {
        return $this->photo_path ?? $this->member?->photo_path;
    }

    /** Everyone may see their own photo, also without permission to see users. */
    public function photoUrl(self $viewer): ?string
    {
        $path = $this->shownPhotoPath();

        if ($path === null) {
            return null;
        }

        $version = ['v' => substr(md5($path), 0, 8)];

        return $viewer->is($this) ? route('account.photo', $version) : route('users.photo', ['user' => $this, ...$version]);
    }

    public function isSuperAdmin(): bool
    {
        return $this->isOwner() || $this->hasRole(BuiltInRole::SuperAdmin->value);
    }

    public function preferredLocale(): string
    {
        return $this->locale;
    }

    public function auditModule(): string
    {
        return 'users';
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    /** @return list<string> */
    public function auditMasked(): array
    {
        return ['password', 'photo_path'];
    }

    /** @return list<string> */
    public function auditIgnored(): array
    {
        return ['remember_token', 'locale'];
    }
}
