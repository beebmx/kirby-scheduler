<?php

use Beebmx\KirbyScheduler\Schedule;
use Illuminate\Support\Carbon;

it('only runs the tasks that are due', function (Closure $kirby) {
    Carbon::setTestNow(Carbon::parse('2026-11-27 10:15:00', 'UTC'));

    $ran = [];

    $task = function (string $name) use (&$ran): Closure {
        return function () use (&$ran, $name) {
            $ran[] = $name;
        };
    };

    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) use ($task) {
            $schedule->call($task('daily'))->daily()->name('daily');
            $schedule->call($task('hourly'))->hourly()->name('hourly');
            $schedule->call($task('hourly-at-15'))->hourlyAt(15)->name('hourly-at-15');
            $schedule->call($task('every-five-minutes'))->everyFiveMinutes()->name('every-five-minutes');
            $schedule->call($task('every-ten-minutes'))->everyTenMinutes()->name('every-ten-minutes');
            $schedule->call($task('skipped'))->everyMinute()->skip(true)->name('skipped');
            $schedule->call($task('when'))->everyMinute()->when(true)->name('when');
        },
    ]);

    captureOutput(fn () => Schedule::instance()->run());

    expect($ran)->toBe(['hourly-at-15', 'every-five-minutes', 'when']);
})->with('kirby');

it('returns the due events', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-27 00:00:00', 'UTC'));

    KirbyInstance();

    Schedule::instance()->call(fn () => null)->daily()->name('daily');
    Schedule::instance()->call(fn () => null)->dailyAt('12:00')->name('noon');

    expect(Schedule::instance()->dueEvents()->map->description->all())
        ->toBe(['daily']);
});

it('checks if the tasks are due in the scheduler timezone', function (string $timezone, int $due) {
    Carbon::setTestNow(Carbon::parse('2026-11-27 16:15:00', 'UTC'));

    KirbyInstance(scheduler: [
        'timezone' => $timezone,
    ]);

    Schedule::instance()->call(fn () => null)->dailyAt('10:15')->name('local');

    expect(Schedule::instance()->dueEvents())
        ->toHaveCount($due);
})->with([
    'America/Mexico_City (10:15)' => ['America/Mexico_City', 1],
    'UTC (16:15)' => ['UTC', 0],
]);

afterEach(function () {
    Schedule::destroy();
});
