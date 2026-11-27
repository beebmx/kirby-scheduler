<?php

use Beebmx\KirbyScheduler\Enums\Process;
use Beebmx\KirbyScheduler\Facades\Schedule as Facade;
use Beebmx\KirbyScheduler\Schedule;
use Illuminate\Support\Carbon;

/*
|--------------------------------------------------------------------------
| Deprecated namespace
|--------------------------------------------------------------------------
|
| Version 1.x used `Beebmx\KirbScheduler` (with a typo), which must keep
| working as an alias of `Beebmx\KirbyScheduler` (see `aliases.php`).
|
*/

beforeEach(function () {
    Carbon::setTestNow(Carbon::now());
});

it('aliases the deprecated namespace', function (string $deprecated, string $current) {
    expect(class_exists($deprecated) || enum_exists($deprecated))
        ->toBeTrue()
        ->and((new ReflectionClass($deprecated))->getName())
        ->toBe($current);
})->with([
    'schedule' => ['Beebmx\\KirbScheduler\\Schedule', Schedule::class],
    'facade' => ['Beebmx\\KirbScheduler\\Facades\\Schedule', Facade::class],
    'enum' => ['Beebmx\\KirbScheduler\\Enums\\Process', Process::class],
]);

it('accepts the deprecated schedule as a type', function () {
    $ran = false;

    KirbyInstance(scheduler: [
        'schedule' => function (Beebmx\KirbScheduler\Schedule $schedule) use (&$ran) {
            $schedule->call(function () use (&$ran) {
                $ran = true;
            })->everyMinute()->name('deprecated');
        },
    ]);

    captureOutput(fn () => Schedule::instance()->run());

    expect($ran)->toBeTrue();
});

it('runs tasks from the deprecated facade', function () {
    $ran = false;

    KirbyInstance();

    Beebmx\KirbScheduler\Facades\Schedule::call(function () use (&$ran) {
        $ran = true;
    })->everyMinute()->name('deprecated');

    captureOutput(fn () => Facade::run());

    expect($ran)->toBeTrue();
});

it('does not alias unknown classes', function () {
    expect(class_exists('Beebmx\\KirbScheduler\\Unknown'))->toBeFalse();
});

afterEach(function () {
    Schedule::destroy();
});
