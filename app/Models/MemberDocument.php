<?php

namespace App\Models;

use App\Models\Concerns\TracksUsers;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A private file about a member, such as a copy of the NID.
 *
 * @property CarbonInterface|null $created_at
 */
class MemberDocument extends Model
{
    use TracksUsers;

    protected $guarded = [];
}
