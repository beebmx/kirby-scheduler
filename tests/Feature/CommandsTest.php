<?php

use Beebmx\KirbyScheduler\Console\ScheduleListCommand;
use Beebmx\KirbyScheduler\Console\ScheduleRunCommand;
use Beebmx\KirbyScheduler\Console\ScheduleTestCommand;
use Beebmx\KirbyScheduler\Console\ScheduleWorkCommand;
use Beebmx\KirbyScheduler\Exceptions\FailedTasksException;
use Beebmx\KirbyScheduler\Schedule;
use Illuminate\Support\Carbon;
use Kirby\CLI\CLI;
use Kirby\Filesystem\F;
use Tests\Fakes\Cli as FakeCli;

beforeEach(function () {
    Carbon::setTestNow(Carbon::now());
    KirbyInstance();
});

it('exists a schedule:run command as plugins', function () {
    expect((new CLI)->commands()['plugins'])
        ->toContain('schedule:run');
});

test('the command schedule:run exists', function () {
    (new CLI)
        ->load('schedule:run');
})->throwsNoExceptions();

test('the command schedule:work exists', function () {
    (new CLI)
        ->load('schedule:work');
})->throwsNoExceptions();

test('the command schedule:list exists', function () {
    (new CLI)
        ->load('schedule:list');
})->throwsNoExceptions();

test('the command schedule:test exists', function () {
    (new CLI)
        ->load('schedule:test');
})->throwsNoExceptions();

it('runs the due tasks with schedule:run', function (Closure $kirby) {
    $ran = [];

    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) use (&$ran) {
            $schedule->call(function () use (&$ran) {
                $ran[] = 'run';
            })->everyMinute()->name('run');
        },
    ]);

    $output = captureOutput(fn () => (new ScheduleRunCommand)(new FakeCli));

    expect($ran)
        ->toBe(['run'])
        ->and($output)
        ->toMatch('/Running \[run\].*DONE/');
})->with('kirby');

it('lists the scheduled tasks with schedule:list', function (Closure $kirby) {
    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) {
            $schedule->call(fn () => null)->daily()->name('listed');
        },
    ]);

    $output = captureOutput(fn () => (new ScheduleListCommand)(new FakeCli));

    expect($output)
        ->toContain('0 0 * * *')
        ->toContain('listed');
})->with('kirby');

it('runs a named task with schedule:test, even when it is not due', function (Closure $kirby) {
    $ran = [];

    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) use (&$ran) {
            $schedule->call(function () use (&$ran) {
                $ran[] = 'named';
            })->yearly()->name('named');
            $schedule->call(function () use (&$ran) {
                $ran[] = 'other';
            })->yearly()->name('other');
        },
    ]);

    $cli = new FakeCli(['name' => 'named']);

    $output = captureOutput(fn () => (new ScheduleTestCommand)($cli));

    expect($ran)
        ->toBe(['named'])
        ->and($output)
        ->toMatch('/Running \[named\].*DONE/');
})->with('kirby');

it('shows a message when schedule:test does not find the task', function (Closure $kirby) {
    $ran = false;

    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) use (&$ran) {
            $schedule->call(function () use (&$ran) {
                $ran = true;
            })->daily()->name('named');
        },
    ]);

    $cli = new FakeCli(['name' => 'missing']);

    $output = captureOutput(fn () => (new ScheduleTestCommand)($cli));

    expect($ran)
        ->toBeFalse()
        ->and($output)
        ->toContain('No matching scheduled command found.');
})->with('kirby');

it('requires a task name for schedule:test', function (?string $name) {
    $ran = false;

    KirbyInstance(scheduler: [
        'schedule' => function (Schedule $schedule) use (&$ran) {
            $schedule->call(function () use (&$ran) {
                $ran = true;
            })->daily()->name('named');
        },
    ]);

    $cli = new FakeCli(['name' => $name]);

    (new ScheduleTestCommand)($cli);

    expect($cli->errors)
        ->toBe(['You must provide the name of the scheduled task to test.'])
        ->and($ran)
        ->toBeFalse();
})->with([
    'empty' => '',
    'blank' => '   ',
    'missing' => null,
]);

it('fails schedule:run when tasks failed, after running all of them', function (Closure $kirby, int $failing, string $message) {
    $ran = [];

    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) use (&$ran, $failing) {
            foreach (range(1, $failing) as $task) {
                $schedule->call(fn () => throw new RuntimeException('Task failed'))->everyMinute()->name("failing-{$task}");
            }

            $schedule->call(function () use (&$ran) {
                $ran[] = 'passing';
            })->everyMinute()->name('passing');
        },
    ]);

    $exception = null;

    $output = captureOutput(function () use (&$exception) {
        try {
            (new ScheduleRunCommand)(new FakeCli);
        } catch (FailedTasksException $e) {
            $exception = $e;
        }
    });

    expect($exception)
        ->toBeInstanceOf(FailedTasksException::class)
        ->and($exception->getMessage())
        ->toBe($message)
        ->and($exception->failures)
        ->toHaveCount($failing)
        ->and($ran)
        ->toBe(['passing'])
        ->and($output)
        ->toContain('Scheduled task [failing-1] failed: Task failed');
})->with('kirby')->with([
    'one task' => [1, '1 scheduled task failed.'],
    'two tasks' => [2, '2 scheduled tasks failed.'],
]);

it('runs the scheduler in a new process with schedule:work', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-27 10:15:00'));

    $command = new ScheduleWorkCommand([
        PHP_BINARY,
        fixtures('plugin.php'),
        json_encode(['beebmx.scheduler' => ['tasks' => fixtures('routes/plugin.php')]]),
    ]);

    $output = captureOutput(fn () => $command->work(runs: 1));

    // The output of the process is printed (with any error, like deprecation notices)
    expect($output)
        ->toMatch('/Running \[plugin\.tasks\].*DONE/')
        ->and(F::read(fixtures('tmp/plugin.txt')))
        ->toBe('done');
});

it('runs the same Kirby CLI with schedule:work', function () {
    expect((new ScheduleWorkCommand)->command())
        ->toBe([PHP_BINARY, $_SERVER['argv'][0], 'schedule:run']);
});

afterEach(function () {
    Schedule::destroy();
});

afterAll(function () {
    F::remove(fixtures('tmp/plugin.txt'));
});
