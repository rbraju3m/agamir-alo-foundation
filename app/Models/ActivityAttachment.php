<?php

namespace App\Models;

use App\Models\Concerns\TracksUsers;
use Illuminate\Database\Eloquent\Model;

/** A private file of an activity, such as a photo or a plan. */
class ActivityAttachment extends Model
{
    use TracksUsers;

    protected $guarded = [];
}
