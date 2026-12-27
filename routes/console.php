<?php

use App\Models\PageVisit;
use Illuminate\Support\Facades\Schedule;

// Every day, not only on the first, so a day when the server was off is made up for.
Schedule::command('fees:create-dues')->dailyAt('00:15');

// Which pages were opened is kept for a year. Sign-ins and changes are kept for good.
Schedule::command('model:prune', ['--model' => [PageVisit::class]])->dailyAt('02:30');
