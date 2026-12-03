<?php

use Illuminate\Support\Facades\Schedule;

// Expiry checks also run during actions; this scheduled cleanup catches the rest (P9).
Schedule::command('vendra:expire')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('vendra:retention')->dailyAt('02:30');
// Day-before booking reminders (each booking gets at most one).
Schedule::command('vendra:remind')->hourly()->withoutOverlapping();
// Owners' morning summary (7 AM in each business's timezone; the command checks the hour).
Schedule::command('vendra:daily-summary')->hourlyAt(2)->withoutOverlapping();
// Encrypted nightly backup (not in the public demo, which resets itself).
Schedule::command('vendra:backup')->dailyAt('18:15')->withoutOverlapping() // 02:15 Manila
    ->when(fn () => config('vendra.backups_enabled') && ! config('vendra.public_demo'));

// Public demo only (the command does nothing otherwise): fresh fictional data every 6 hours.
Schedule::command('vendra:demo-reset')->everySixHours();

// Vendra Control: delayed changes (also run whenever Control or Vendra is used) and the nightly audit check.
Schedule::command('control:run-pending')->everyMinute()->withoutOverlapping();
Schedule::command('control:verify-audit')->dailyAt('18:40') // 02:40 Manila
    ->when(fn () => (string) config('control.path') !== '' && ! config('control.demo'));

// Plans: reminders 7 days before the end, 7 days' grace, then Libre (also runs after requests on sleeping hosts).
Schedule::command('vendra:billing')->dailyAt('00:10'); // 08:10 Manila
