<?php

use Beebmx\KirbyBlade\Application as BladeApplication;
use Beebmx\KirbyBlade\Template;
use Beebmx\KirbyScheduler\Schedule;
use Illuminate\Container\Container;
use Illuminate\Support\Carbon;
use Kirby\Filesystem\F;

/*
|--------------------------------------------------------------------------
| kirby-blade integration
|--------------------------------------------------------------------------
|
| `beebmx/kirby-blade` is an optional dependency, so these tests are only
| registered when it's installed:
|
| composer require --dev beebmx/kirby-blade --no-update
| composer update
| composer test -- --group=blade
|
*/

if (! isBladeInstalled()) {
    return;
}

pest()->group('blade');

beforeEach(function () {
    Carbon::setTestNow(Carbon::now());
});

it('boots kirby-blade before the scheduler with the default bootstrap', function () {
    $kirby = KirbyBladeInstance();

    expect($kirby->option('beebmx.kirby-blade.bootstrap'))
        ->toBeTrue()
        ->and(Container::getInstance()->bound('view'))
        ->toBeTrue();

    $blade = Template::boot();

    expect(Schedule::instance()->container())
        ->toBe($blade->container())
        ->and(Template::boot())
        ->toBe($blade);
});

it('does not boot kirby-blade when bootstrap is disabled until the scheduler starts', function () {
    KirbyBladeInstance(blade: ['bootstrap' => false]);

    expect(Container::getInstance()->bound('view'))
        ->toBeFalse();

    Schedule::instance();

    expect(Container::getInstance()->bound('view'))
        ->toBeTrue();
});

it('works when kirby-blade is installed but not loaded', function () {
    $file = fixtures('tmp/not-loaded-'.Carbon::now()->getTimestampMs().'.txt');

    $kirby = KirbyInstance(scheduler: [
        'schedule' => function (Schedule $schedule) use ($file) {
            $schedule->call(fn () => F::write($file, 'done'))->everyMinute()->name('not.loaded');
        },
    ]);

    Schedule::instance()->run();

    expect($kirby->plugin('beebmx/kirby-blade'))
        ->toBeNull()
        ->and(Container::getInstance()->bound('view'))
        ->toBeFalse()
        ->and(F::read($file))
        ->toBe('done');
});

it('triggers the scheduler hooks with kirby-blade loaded', function () {
    $calls = [];

    KirbyBladeInstance(hooks: [
        'beebmx.scheduler.run:before' => function () use (&$calls) {
            $calls[] = 'before';
        },
        'beebmx.scheduler.run:after' => function () use (&$calls) {
            $calls[] = 'after';
        },
    ]);

    Schedule::instance()->run();

    expect($calls)->toBe(['before', 'after']);
});

it('shares the kirby-blade container', function () {
    KirbyBladeInstance();

    expect(Schedule::instance()->container())
        ->toBeInstanceOf(BladeApplication::class)
        ->toBe(Template::boot()->container());
});

it('keeps the kirby-blade configuration when the scheduler starts', function () {
    KirbyBladeInstance();

    $config = Schedule::instance()->container()->make('config');

    expect($config->get('view.compiled'))
        ->toBe(fixtures('cache/views'))
        ->and($config->get('cache.default'))
        ->toBe('array')
        ->and(Template::boot()->make('scheduler', ['name' => 'Kirby'])->render())
        ->toBe('Hello Kirby');
});

it('boots kirby-blade after the scheduler when bootstrap is disabled', function () {
    KirbyBladeInstance(blade: ['bootstrap' => false]);

    Schedule::instance()->run();

    expect(Template::boot()->make('scheduler', ['name' => 'Scheduler'])->render())
        ->toBe('Hello Scheduler')
        ->and(Schedule::instance()->container()->make('config')->get('cache.default'))
        ->toBe('array');
});

it('renders blade views inside scheduled tasks', function (bool $bootstrap) {
    $file = fixtures('tmp/blade-'.Carbon::now()->getTimestampMs().'.txt');

    KirbyBladeInstance(scheduler: [
        'schedule' => function (Schedule $schedule) use ($file) {
            $schedule->call(function () use ($file) {
                F::write($file, Template::boot()->make('scheduler', ['name' => 'Task'])->render());
            })->everyMinute()->name('blade.task');
        },
    ], blade: ['bootstrap' => $bootstrap]);

    Schedule::instance()->run();

    expect(F::read($file))
        ->toBe('Hello Task');
})->with([
    'bootstrap enabled' => true,
    'bootstrap disabled' => false,
]);

it('runs scheduled tasks after rendering blade views', function () {
    $file = fixtures('tmp/after-blade-'.Carbon::now()->getTimestampMs().'.txt');

    KirbyBladeInstance(scheduler: [
        'schedule' => function (Schedule $schedule) use ($file) {
            $schedule->call(fn () => F::write($file, 'done'))->everyMinute()->name('after.blade');
        },
    ]);

    // Template::render() terminates the shared container after each render
    expect(Template::boot()->make('scheduler', ['name' => 'Kirby'])->render())
        ->toBe('Hello Kirby');

    Schedule::instance()->run();

    expect(F::read($file))
        ->toBe('done');
});

it('renders blade views after the scheduler is destroyed', function () {
    KirbyBladeInstance();

    Schedule::instance()->run();
    Schedule::destroy();

    expect(Template::boot()->make('scheduler', ['name' => 'Again'])->render())
        ->toBe('Hello Again');

    Schedule::instance()->run();

    expect(Template::boot()->make('scheduler', ['name' => 'Again'])->render())
        ->toBe('Hello Again');
});

it('lists scheduled tasks with kirby-blade installed', function () {
    KirbyBladeInstance(scheduler: [
        'schedule' => function (Schedule $schedule) {
            $schedule->call(fn () => null)->daily()->name('blade.listed');
        },
    ]);

    ob_start();
    Schedule::instance()->list();
    $output = ob_get_clean();

    expect($output)->toContain('blade.listed');
});

afterEach(function () {
    Schedule::destroy();
});

afterAll(function () {
    foreach (glob(fixtures('tmp/*')) as $tmp) {
        F::remove($tmp);
    }
});
