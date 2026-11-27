<?php

declare(strict_types=1);

namespace Beebmx\KirbyScheduler\Console;

use Beebmx\KirbyScheduler\Facades\Schedule;
use Kirby\CLI\CLI;

final class ScheduleListCommand
{
    public function __invoke(CLI $cli): void
    {
        Schedule::list();
    }
}
