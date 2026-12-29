<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\MemberStatus;
use App\Models\Concerns\LogsChanges;
use App\Models\Concerns\TracksUsers;
use App\Support\Digits;
use Carbon\CarbonInterface;
use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A person in the register. Members cannot sign in unless a user is linked to them.
 * Change status, type and number only through App\Services\MemberRegister.
 *
 * @property CarbonInterface|null $created_at
 * @property string|null $present_village
 * @property string|null $present_post
 * @property string|null $present_thana
 * @property string|null $present_district
 * @property string|null $permanent_village
 * @property string|null $permanent_post
 * @property string|null $permanent_thana
 * @property string|null $permanent_district
 * @property int|null $created_by
 */
class Member extends Model
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory, LogsChanges, TracksUsers;

    protected $guarded = [];

    protected $hidden = ['nid_encrypted', 'nid_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'immutable_date',
            'joined_on' => 'immutable_date',
            'fee_from' => 'immutable_date',
            'approved_at' => 'datetime',
            'gender' => Gender::class,
            'status' => MemberStatus::class,
            'nid_encrypted' => 'encrypted',
        ];
    }

    public static function hashNid(string $nid): string
    {
        return hash_hmac('sha256', $nid, config()->string('app.key'));
    }

    /** @return BelongsTo<MemberType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(MemberType::class, 'member_type_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasMany<MemberTypeHistory, $this> */
    public function typeHistory(): HasMany
    {
        return $this->hasMany(MemberTypeHistory::class);
    }

    /** @return HasMany<MemberStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(MemberStatusHistory::class);
    }

    /** @return HasMany<MemberDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(MemberDocument::class);
    }

    /** @return HasMany<CommitteeMember, $this> */
    public function committeePlaces(): HasMany
    {
        return $this->hasMany(CommitteeMember::class);
    }

    /** @return HasMany<AdvisoryAssignment, $this> */
    public function advisoryAssignments(): HasMany
    {
        return $this->hasMany(AdvisoryAssignment::class);
    }

    /** @return HasMany<FeeExemption, $this> */
    public function feeExemptions(): HasMany
    {
        return $this->hasMany(FeeExemption::class);
    }

    /** @return HasMany<MembershipDue, $this> */
    public function dues(): HasMany
    {
        return $this->hasMany(MembershipDue::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return HasMany<TeamMember, $this> */
    public function teamPlaces(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    /** @return HasMany<MeetingAttendance, $this> */
    public function meetingAttendances(): HasMany
    {
        return $this->hasMany(MeetingAttendance::class);
    }

    /** @return HasMany<ActivityMember, $this> */
    public function activityPlaces(): HasMany
    {
        return $this->hasMany(ActivityMember::class);
    }

    /** @return HasOne<User, $this> */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, ?string $search): void
    {
        $search = trim((string) $search);

        if ($search === '') {
            return;
        }

        $digits = Digits::toLatin($search);
        $query->where(fn (Builder $query) => $query
            ->whereLike('name_bn', "%{$search}%")
            ->orWhereLike('name_en', "%{$search}%")
            ->when(ctype_digit($digits), fn (Builder $query) => $query->orWhere('member_no', $digits)->orWhereLike('mobile', "%{$digits}%")));
    }

    /**
     * What a list needs to name a person. Load the type first when it is wanted.
     *
     * @return array{id: int, member_no: int, name: string, name_bn: string, status: string, photo: string|null}
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'member_no' => $this->member_no,
            'name' => $this->name_en ?? $this->name_bn,
            'name_bn' => $this->name_bn,
            'status' => $this->status->value,
            'photo' => $this->photoUrl(),
        ];
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path === null ? null : route('members.photo', ['member' => $this, 'v' => substr(md5($this->photo_path), 0, 8)]);
    }

    public function auditModule(): string
    {
        return 'members';
    }

    public function auditLabel(): string
    {
        return "{$this->member_no} – {$this->name_bn}";
    }

    /** @return list<string> */
    public function auditMasked(): array
    {
        return ['nid_encrypted', 'photo_path'];
    }

    /** Status and type are logged by MemberRegister, with their names and reasons.
     * @return list<string>
     */
    public function auditIgnored(): array
    {
        return ['nid_hash', 'member_type_id', 'status', 'approved_by', 'approved_at', 'import_batch_id'];
    }
}
