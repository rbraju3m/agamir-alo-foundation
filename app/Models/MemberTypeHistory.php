<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change of a member's type. */
class MemberTypeHistory extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['effective_on' => 'immutable_date'];
    }

    /** @return BelongsTo<User, $this> */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /** @return BelongsTo<MemberType, $this> */
    public function toType(): BelongsTo
    {
        return $this->belongsTo(MemberType::class, 'to_type_id');
    }
}
