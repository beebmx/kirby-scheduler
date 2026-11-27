<?php

declare(strict_types=1);

namespace Beebmx\KirbyScheduler\Console;

use Beebmx\KirbyScheduler\Facades\Schedule;
use Kirby\CLI\CLI;

final class ScheduleTestCommand
{
    public function __invoke(CLI $cli): void
    {
        $name = trim((string) $cli->arg('name'));

        if (empty($name)) {
            $cli->error('You must provide the name of the scheduled task to test.');

            return;
        }

        Schedule::test($name);
    }
}
