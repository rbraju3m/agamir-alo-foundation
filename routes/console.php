<?php

use Illuminate\Support\Facades\Schedule;

// Every day, not only on the first, so a day when the server was off is made up for.
Schedule::command('fees:create-dues')->dailyAt('00:15');
