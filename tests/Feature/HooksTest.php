<?php

use Beebmx\KirbyScheduler\Schedule;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::now());
});

it('triggers a hook before schedule runs', function () {
    $callback = null;
    KirbyInstance(hooks: [
        'beebmx.scheduler.run:before' => function () use (&$callback) {
            $callback = 'before runs';
        },
    ]);

    Schedule::instance()->run();

    expect($callback)
        ->toEqual('before runs');
});

it('triggers a hook after schedule runs', function () {
    $callback = null;
    KirbyInstance(hooks: [
        'beebmx.scheduler.run:after' => function () use (&$callback) {
            $callback = 'after runs';
        },
    ]);

    Schedule::instance()->run();

    expect($callback)
        ->toEqual('after runs');
});

it('triggers a hook for every failed task', function (Closure $kirby) {
    $failed = [];

    $kirby(
        scheduler: [
            'schedule' => function (Schedule $schedule) {
                $schedule->call(fn () => throw new RuntimeException('First failed'))->everyMinute()->name('first');
                $schedule->call(fn () => null)->everyMinute()->name('passing');
                $schedule->call(fn () => throw new LogicException('Second failed'))->everyMinute()->name('second');
            },
        ],
        hooks: [
            'beebmx.scheduler.task:failed' => function (Event $task, Throwable $exception) use (&$failed) {
                $failed[] = [$task->description, $exception->getMessage()];
            },
        ],
    );

    captureOutput(fn () => Schedule::instance()->run());

    expect($failed)->toBe([
        ['first', 'First failed'],
        ['second', 'Second failed'],
    ]);
})->with('kirby');

it('passes the failures and the output to the hook after schedule runs', function (Closure $kirby) {
    $after = [];

    $kirby(
        scheduler: [
            'schedule' => function (Schedule $schedule) {
                $schedule->call(fn () => throw new RuntimeException('Task failed'))->everyMinute()->name('failing');
                $schedule->call(fn () => null)->everyMinute()->name('passing');
            },
        ],
        hooks: [
            'beebmx.scheduler.run:after' => function (array $failures, string $output) use (&$after) {
                $after = compact('failures', 'output');
            },
        ],
    );

    $printed = captureOutput(fn () => Schedule::instance()->run());

    expect($after['failures'])
        ->toHaveCount(1)
        ->each->toBeInstanceOf(ScheduledTaskFailed::class)
        ->and($after['failures'][0]->task->description)
        ->toBe('failing')
        ->and($after['output'])
        ->toContain('Running [passing]')
        ->toContain('Scheduled task [failing] failed: Task failed')
        ->and($printed)
        ->toContain($after['output']);
})->with('kirby');

it('runs the hooks with the scheduler running', function () {
    $states = [];

    KirbyInstance(hooks: [
        'beebmx.scheduler.run:before' => function () use (&$states) {
            $states[] = Schedule::instance()->isRunning();
        },
        'beebmx.scheduler.run:after' => function () use (&$states) {
            $states[] = Schedule::instance()->isRunning();
        },
    ]);

    captureOutput(fn () => Schedule::instance()->run());

    expect($states)
        ->toBe([true, true])
        ->and(Schedule::instance()->isTerminated())
        ->toBeTrue();
});

afterEach(function () {
    Schedule::destroy();
});
