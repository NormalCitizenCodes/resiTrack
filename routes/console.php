<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Ends the Pregnant tag once the expected month plus 30 days has passed. Also started by the
// first request of each day (RunDailyHousekeeping) for hosts that run no scheduler.
Schedule::command('sectors:expire-pregnancies')->daily();

// Sectors that depend on age follow birthdays. Also started by RunDailyHousekeeping.
Schedule::command('sectors:refresh-ages')->daily();

// ID files of decided registrations are not kept longer than needed. Also in RunDailyHousekeeping.
Schedule::command('registrations:purge-documents')->daily();

// Certificate requests nobody acted on: reminders after 7 days, closed as not claimed after 30.
// Also in RunDailyHousekeeping.
Schedule::command('documents:follow-up')->daily();
