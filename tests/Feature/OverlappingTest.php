<?php

use Beebmx\KirbyScheduler\Schedule;
use Illuminate\Support\Carbon;
use Kirby\Filesystem\Dir;

/*
|--------------------------------------------------------------------------
| Overlapping and single server tasks
|--------------------------------------------------------------------------
|
| Both use the scheduler `file` cache store (`site/cache/schedule`),
| which must keep working when the container is shared with kirby-blade.
|
*/

beforeEach(function () {
    Carbon::setTestNow(Carbon::now());
    Dir::remove(fixtures('cache/schedule'));
});

it('skips tasks that are still running when they should not overlap', function (Closure $kirby) {
    $runs = 0;

    $kirby();

    $event = Schedule::instance()
        ->call(function () use (&$runs) {
            $runs++;
        })
        ->everyMinute()
        ->name('overlapping')
        ->withoutOverlapping();

    // Simulates the same task still running from a previous run
    $event->mutex->create($event);

    captureOutput(fn () => Schedule::instance()->run());

    expect($runs)
        ->toBe(0)
        ->and(Dir::exists(fixtures('cache/schedule')))
        ->toBeTrue();

    $event->mutex->forget($event);

    captureOutput(fn () => Schedule::instance()->run());

    expect($runs)
        ->toBe(1)
        ->and($event->mutex->exists($event))
        ->toBeFalse();
})->with('kirby');

it('runs tasks on one server only once per minute', function (Closure $kirby) {
    $runs = 0;

    $task = function () use (&$runs) {
        $runs++;
    };

    // Each Kirby instance simulates a server sharing the same cache
    foreach (['first server', 'second server'] as $server) {
        $kirby();

        Schedule::instance()->call($task)->everyMinute()->name('one-server')->onOneServer();

        captureOutput(fn () => Schedule::instance()->run());
    }

    expect($runs)->toBe(1);
})->with('kirby');

afterEach(function () {
    Schedule::destroy();
    Dir::remove(fixtures('cache/schedule'));
});
