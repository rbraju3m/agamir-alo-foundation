<?php

use App\Models\Notice;
use App\Models\PageVisit;
use Illuminate\Support\Facades\Schedule;

// Every day, not only on the first, so a day when the server was off is made up for.
Schedule::command('fees:create-dues')->dailyAt('00:15');

// Which pages were opened is kept for a year, and what the bell said for 90 days after it was read. Sign-ins and changes are kept for good.
Schedule::command('model:prune', ['--model' => [PageVisit::class, Notice::class]])->dailyAt('02:30');
