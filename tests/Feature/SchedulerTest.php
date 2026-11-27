<?php

use Beebmx\KirbyScheduler\Application;
use Beebmx\KirbyScheduler\Schedule;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Support\Carbon;
use Kirby\Filesystem\F;
use Symfony\Component\Console\Output\BufferedOutput;

beforeEach(function () {
    Carbon::setTestNow(Carbon::now());
});

it('can run schedule', function () {
    KirbyInstance();

    Schedule::instance()->run();
})->throwsNoExceptions();

it('calls schedule callback', function () {
    $file = fixtures('tmp/'.Carbon::now()->getTimestampMs().'.txt');

    KirbyInstance(scheduler: [
        'schedule' => function (Schedule $schedule) use ($file) {
            $schedule->call(function () use ($file) {
                F::write($file, null);
            })->everyMinute()->name('demo.file');
        },
    ]);

    Schedule::instance()->run();

    expect(F::exists($file))
        ->toBeTrue();
});

it('calls schedule commands path', function () {
    KirbyInstance(scheduler: [
        'tasks' => __DIR__.'/../Fixtures/routes/tasks.php',
    ]);

    Schedule::instance()->run();

    expect(F::exists(fixtures('tmp/tasks.txt')))
        ->toBeTrue();
});

it('keeps the existing container configuration', function () {
    KirbyInstance();

    // With kirby-blade installed, the scheduler uses its application
    $application = isBladeInstalled() ? 'Beebmx\\KirbyBlade\\Application' : Application::class;

    Container::setInstance($container = new $application);

    $container->instance('config', new Repository(['app.name' => 'Kirby']));

    $config = Schedule::instance()->container()->make('config');

    expect($config->get('app.name'))
        ->toBe('Kirby')
        ->and($config->get('cache.default'))
        ->toBe('array')
        ->and($config->get('cache.stores.file.path'))
        ->toBe(fixtures('cache/schedule'));
});

it('replaces a plain global container', function () {
    $file = fixtures('tmp/container-'.Carbon::now()->getTimestampMs().'.txt');

    KirbyInstance(scheduler: [
        'schedule' => function (Schedule $schedule) use ($file) {
            $schedule->call(fn () => F::write($file, 'done'))->everyMinute()->name('container');
        },
    ]);

    Container::setInstance($plain = new Container);

    Schedule::instance()->run();

    expect(Schedule::instance()->container())
        ->not->toBe($plain)
        ->toBe(Container::getInstance())
        ->and(F::read($file))
        ->toBe('done');
});

it('loads the tasks from the options without running them', function (Closure $kirby) {
    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) {
            $schedule->call(fn () => null)->everyMinute()->name('closure');
        },
        'tasks' => fixtures('routes/tasks.php'),
    ]);

    expect(array_map(fn ($event) => $event->description, Schedule::instance()->events()))
        ->toBe(['closure', 'demo.tasks'])
        ->and(Schedule::instance()->dueEvents())
        ->toHaveCount(2);
})->with('kirby');

it('loads the tasks from the options when other tasks were added first', function (Closure $kirby) {
    $ran = [];

    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) use (&$ran) {
            $schedule->call(function () use (&$ran) {
                $ran[] = 'option';
            })->everyMinute()->name('option');
        },
    ]);

    Schedule::instance()->call(function () use (&$ran) {
        $ran[] = 'code';
    })->everyMinute()->name('code');

    captureOutput(fn () => Schedule::instance()->run());

    expect($ran)->toBe(['code', 'option']);
})->with('kirby');

it('loads the tasks from the options only once', function (Closure $kirby) {
    $loaded = 0;

    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) use (&$loaded) {
            $loaded++;
            $schedule->call(fn () => null)->everyMinute()->name('once');
        },
    ]);

    Schedule::instance()->events();
    captureOutput(fn () => Schedule::instance()->run());
    captureOutput(fn () => Schedule::instance()->run());
    captureOutput(fn () => Schedule::instance()->list());

    expect($loaded)
        ->toBe(1)
        ->and(Schedule::instance()->events())
        ->toHaveCount(1);
})->with('kirby');

it('writes the output in the given output instead of printing it', function (Closure $kirby) {
    $kirby(scheduler: [
        'schedule' => function (Schedule $schedule) {
            $schedule->call(fn () => null)->everyMinute()->name('written');
        },
    ]);

    $run = new BufferedOutput;
    $list = new BufferedOutput;
    $test = new BufferedOutput;

    $printed = captureOutput(function () use ($run, $list, $test) {
        Schedule::instance()->run($run);
        Schedule::instance()->list($list);
        Schedule::instance()->test('written', $test);
    });

    expect($printed)
        ->toBe('')
        ->and($run->fetch())
        ->toMatch('/Running \[written\].*DONE/')
        ->and($list->fetch())
        ->toContain('written')
        ->and($test->fetch())
        ->toMatch('/Running \[written\].*DONE/');
})->with('kirby');

it('is not running unit tests', function () {
    expect((new Application)->runningUnitTests())->toBeFalse();
});

afterEach(function () {
    Schedule::destroy();
});

afterAll(function () {
    foreach (glob(fixtures('tmp/*')) as $tmp) {
        F::remove($tmp);
    }
});
