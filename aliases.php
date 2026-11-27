<?php

/*
|--------------------------------------------------------------------------
| Deprecated namespace
|--------------------------------------------------------------------------
|
| Version 1.x used the `Beebmx\KirbScheduler` namespace (with a typo).
| It still works, but it's deprecated in favor of `Beebmx\KirbyScheduler`.
|
*/

// Aliased right away, since it's used as a type (like `function (Schedule $schedule)`)
// and PHP doesn't autoload classes to check types
if (! class_exists('Beebmx\\KirbScheduler\\Schedule', false)) {
    class_alias('Beebmx\\KirbyScheduler\\Schedule', 'Beebmx\\KirbScheduler\\Schedule');
}

// Any other class is aliased when it's used
spl_autoload_register(static function (string $class): void {
    $deprecated = 'Beebmx\\KirbScheduler\\';

    if (! str_starts_with($class, $deprecated)) {
        return;
    }

    $current = 'Beebmx\\KirbyScheduler\\'.substr($class, strlen($deprecated));

    if (class_exists($current) || interface_exists($current) || enum_exists($current)) {
        class_alias($current, $class);
    }
});
