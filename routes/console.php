<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Every login issues a new token, so expired ones are removed instead of
// accumulating in personal_access_tokens forever.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
