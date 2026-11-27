<?php

use Beebmx\KirbyScheduler\Facades\Schedule;
use Kirby\Filesystem\F;

// Used by `tests/Fixtures/plugin.php`, which runs without the Pest helpers
Schedule::call(function () {
    F::write(dirname(__DIR__).'/tmp/plugin.txt', 'done');
})->everyMinute()->name('plugin.tasks');
