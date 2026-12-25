<?php

namespace App\Models;

use App\Models\Concerns\TracksUsers;
use Illuminate\Database\Eloquent\Model;

/** A private file that proves an entry, such as a shop's bill. */
class TransactionAttachment extends Model
{
    use TracksUsers;

    protected $guarded = [];
}
