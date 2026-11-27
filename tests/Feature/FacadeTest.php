<?php

use Beebmx\KirbyScheduler\Facades\Schedule;
use Illuminate\Support\Carbon;
use Kirby\Filesystem\F;

beforeEach(function () {
    Carbon::setTestNow(Carbon::now());
});

it('groups tasks with shared settings', function (Closure $kirby) {
    $kirby();

    Schedule::daily()
        ->timezone('America/Mexico_City')
        ->group(function () {
            Schedule::call(fn () => null)->name('grouped');
            Schedule::exec('echo grouped');
        });

    Schedule::call(fn () => null)->hourly()->name('outside');

    expect(array_map(fn ($event) => [$event->expression, $event->timezone], Schedule::events()))
        ->toBe([
            ['0 0 * * *', 'America/Mexico_City'],
            ['0 0 * * *', 'America/Mexico_City'],
            ['0 * * * *', 'UTC'],
        ]);
})->with('kirby');

it('runs shell commands', function (Closure $kirby) {
    $file = fixtures('tmp/exec-'.Carbon::now()->getTimestampMs().'.txt');

    $kirby();

    Schedule::exec('touch '.escapeshellarg($file))->everyMinute();

    captureOutput(fn () => Schedule::run());

    expect(F::exists($file))->toBeTrue();
})->with('kirby');

it('formats commands with the php binary', function () {
    KirbyInstance();

    expect(Schedule::formatCommandString('script.php'))
        ->toEndWith(' script.php')
        ->toContain(basename(PHP_BINARY));
});

it('throws an exception for unknown methods', function () {
    KirbyInstance();

    Schedule::unknownMethod();
})->throws(BadMethodCallException::class, 'Method Beebmx\KirbyScheduler\Schedule::unknownMethod does not exist.');

afterEach(function () {
    Beebmx\KirbyScheduler\Schedule::destroy();
});

afterAll(function () {
    foreach (glob(fixtures('tmp/*')) as $tmp) {
        F::remove($tmp);
    }
});
