<?php

use Beebmx\KirbyScheduler\Schedule;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::now());
});

it('keeps running the remaining tasks when a task fails', function (Closure $kirby) {
    $ran = [];

    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) use (&$ran) {
            $schedule->call(fn () => throw new RuntimeException('Task failed'))->everyMinute()->name('failing');
            $schedule->call(function () use (&$ran) {
                $ran[] = 'next';
            })->everyMinute()->name('next');
        },
    ]);

    captureOutput(fn () => Schedule::instance()->run());

    expect($ran)
        ->toBe(['next'])
        ->and(Schedule::instance()->isTerminated())
        ->toBeTrue()
        ->and(Schedule::instance()->failures())
        ->toHaveCount(1)
        ->and(Schedule::instance()->failures()[0]->exception->getMessage())
        ->toBe('Task failed');
})->with('kirby');

it('lists the failed tasks in the output', function (Closure $kirby) {
    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) {
            $schedule->call(fn () => throw new RuntimeException('Task failed'))->everyMinute()->name('failing');
            $schedule->call(fn () => null)->everyMinute()->name('passing');
        },
    ]);

    $output = captureOutput(fn () => Schedule::instance()->run());

    // Laravel shows every task as DONE, so failures are listed after the run
    expect($output)
        ->toContain('Scheduled task [failing] failed: Task failed')
        ->not->toContain('Scheduled task [passing] failed');
})->with('kirby');

it('triggers the hooks when a task fails', function (Closure $kirby) {
    $calls = [];

    $kirby(
        scheduler: [
            'schedule' => function (Schedule $schedule) {
                $schedule->call(fn () => throw new RuntimeException('Task failed'))->everyMinute()->name('failing');
            },
        ],
        hooks: [
            'beebmx.scheduler.run:before' => function () use (&$calls) {
                $calls[] = 'before';
            },
            'beebmx.scheduler.run:after' => function () use (&$calls) {
                $calls[] = 'after';
            },
        ],
    );

    captureOutput(fn () => Schedule::instance()->run());

    expect($calls)->toBe(['before', 'after']);
})->with('kirby');

it('calls the failure and success callbacks', function (Closure $kirby) {
    $calls = [];

    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) use (&$calls) {
            $schedule->call(fn () => throw new RuntimeException('Task failed'))
                ->everyMinute()
                ->name('failing')
                ->onFailure(function () use (&$calls) {
                    $calls[] = 'failure';
                });

            $schedule->call(fn () => null)
                ->everyMinute()
                ->name('passing')
                ->onSuccess(function () use (&$calls) {
                    $calls[] = 'success';
                });
        },
    ]);

    captureOutput(fn () => Schedule::instance()->run());

    expect($calls)->toBe(['failure', 'success']);
})->with('kirby');

it('keeps running the remaining tasks when a shell command fails', function (Closure $kirby) {
    $ran = [];

    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) use (&$ran) {
            $schedule->exec('exit 1')->everyMinute();
            $schedule->call(function () use (&$ran) {
                $ran[] = 'next';
            })->everyMinute()->name('next');
        },
    ]);

    $output = captureOutput(fn () => Schedule::instance()->run());

    expect($ran)
        ->toBe(['next'])
        ->and($output)
        ->toContain('failed with exit code [1]');
})->with('kirby');

it('resets the failures on every run', function (Closure $kirby) {
    $fails = true;

    $kirby();

    Schedule::instance()->call(function () use (&$fails) {
        if ($fails) {
            throw new RuntimeException('Task failed');
        }
    })->everyMinute()->name('flaky');

    captureOutput(fn () => Schedule::instance()->run());

    expect(Schedule::instance()->failures())->toHaveCount(1);

    $fails = false;

    $output = captureOutput(fn () => Schedule::instance()->run());

    expect(Schedule::instance()->failures())
        ->toBeEmpty()
        ->and($output)
        ->not->toContain('failed');
})->with('kirby');

afterEach(function () {
    Schedule::destroy();
});
