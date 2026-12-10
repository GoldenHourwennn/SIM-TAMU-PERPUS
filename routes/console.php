<?php

use App\Models\TeamInvitation;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    TeamInvitation::query()
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->delete();
})->daily()->description('Delete expired team invitations');

if (! app()->runningUnitTests()) {
    Schedule::command('google-form:sync')
        ->everyMinute()
        ->withoutOverlapping()
        ->description('Sinkronisasi berkala respon Google Form dari Spreadsheet');
}
