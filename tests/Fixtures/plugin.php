<?php

/*
|--------------------------------------------------------------------------
| Plugin loader
|--------------------------------------------------------------------------
|
| Loads the plugin through its `index.php` file, like Kirby does, and prints
| the result as JSON. It runs in a separate process (see `loadPlugin()`),
| since Kirby registers each plugin only once per process.
|
| Usage: php tests/Fixtures/plugin.php '{"beebmx.scheduler": {...}}'
|
*/

use Beebmx\KirbyScheduler\Facades\Schedule;
use Kirby\Cms\App;

const KIRBY_HELPER_E = false;
const KIRBY_HELPER_DUMP = false;

// Keeps the output as JSON, even with deprecation notices (like older dependencies)
ini_set('display_errors', 'stderr');

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';
require $root.'/index.php';

App::$enableWhoops = false;

$kirby = new App([
    'roots' => [
        'index' => '/dev/null',
        'base' => __DIR__,
        'cache' => __DIR__.'/cache',
    ],
    'options' => json_decode($argv[1] ?? '{}', true, flags: JSON_THROW_ON_ERROR),
]);

$output = captureSchedulerOutput();

echo json_encode([
    'plugin' => $kirby->plugin('beebmx/scheduler')?->name(),
    'commands' => array_keys($kirby->extensions('commands')),
    'options' => [
        'schedule' => $kirby->option('beebmx.scheduler.schedule'),
        'tasks' => $kirby->option('beebmx.scheduler.tasks'),
        'timezone' => $kirby->option('beebmx.scheduler.timezone'),
    ],
    'output' => $output,
], JSON_THROW_ON_ERROR);

function captureSchedulerOutput(): string
{
    ob_start();

    Schedule::run();

    return (string) ob_get_clean();
}
