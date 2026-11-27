<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

use Beebmx\KirbyScheduler\Schedule;
use Illuminate\Container\Container;
use Kirby\Cms\App;
use Symfony\Component\Process\Process;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Creates a Kirby instance without `beebmx/kirby-blade` loaded,
 * even when it's installed
 */
function KirbyInstance(array $roots = [], array $scheduler = [], array $hooks = [], array $options = []): App
{
    bladePlugin(loaded: false);

    return createKirby($roots, $scheduler, $hooks, $options);
}

/**
 * Creates a Kirby instance with `beebmx/kirby-blade` loaded as a plugin
 * (Composer installs it in `tests/Fixtures/site/plugins`)
 */
function KirbyBladeInstance(array $scheduler = [], array $blade = [], array $hooks = []): App
{
    bladePlugin(loaded: true);

    return createKirby(
        roots: [
            'plugins' => fixtures('site/plugins'),
            'templates' => fixtures('site/templates'),
            'snippets' => fixtures('site/snippets'),
        ],
        scheduler: $scheduler,
        hooks: $hooks,
        options: [
            'beebmx.kirby-blade' => array_merge([
                'views' => fixtures('cache/views'),
            ], $blade),
        ],
    );
}

function createKirby(array $roots = [], array $scheduler = [], array $hooks = [], array $options = []): App
{
    // Every test starts with a fresh scheduler and container
    Schedule::destroy();
    Container::setInstance(null);

    App::$enableWhoops = false;

    return new App([
        'roots' => array_merge([
            'index' => '/dev/null',
            'base' => $base = dirname(__DIR__).'/tests/Fixtures',
            'cache' => $base.'/cache',
        ], $roots),
        'commands' => require dirname(__DIR__).'/extensions/commands.php',
        'options' => array_merge([
            'hooks' => $hooks,
            'beebmx.scheduler' => array_merge(
                require dirname(__DIR__).'/extensions/options.php',
                $scheduler
            ),
        ], $options),
    ]);
}

/**
 * Kirby keeps the loaded plugins in a static registry and loads each plugin
 * file only once, so the `beebmx/kirby-blade` plugin is stashed between
 * tests to keep the "with" and "without" kirby-blade scenarios isolated.
 */
function bladePlugin(bool $loaded): void
{
    static $stash = null;

    Closure::bind(static function () use ($loaded, &$stash): void {
        if ($loaded === false && isset(static::$plugins['beebmx/kirby-blade'])) {
            $stash = static::$plugins['beebmx/kirby-blade'];
            unset(static::$plugins['beebmx/kirby-blade']);
        }

        if ($loaded === true && $stash !== null) {
            static::$plugins['beebmx/kirby-blade'] = $stash;
        }
    }, null, App::class)();
}

/**
 * Runs a test without kirby-blade, and also with it when it's installed
 */
dataset('kirby', function () {
    yield 'without kirby-blade' => [fn (mixed ...$args): App => KirbyInstance(...$args)];

    if (isBladeInstalled()) {
        yield 'with kirby-blade' => [fn (mixed ...$args): App => KirbyBladeInstance(...$args)];
    }
});

/**
 * Returns what the callback prints (the scheduler commands echo their output)
 */
function captureOutput(callable $callback): string
{
    ob_start();

    try {
        $callback();
    } finally {
        $output = (string) ob_get_clean();
    }

    return $output;
}

/**
 * Loads the plugin through its `index.php` file in a separate process,
 * since Kirby registers each plugin only once per process
 */
function loadPlugin(array $options = []): array
{
    $process = new Process([PHP_BINARY, fixtures('plugin.php'), json_encode($options)]);

    $process->mustRun();

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

function isBladeInstalled(): bool
{
    return class_exists('Beebmx\\KirbyBlade\\Application');
}

function fixtures(string $path): string
{
    return dirname(__DIR__).'/tests/Fixtures/'.$path;
}
