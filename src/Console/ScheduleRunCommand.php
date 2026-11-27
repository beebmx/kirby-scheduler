<?php

declare(strict_types=1);

namespace Beebmx\KirbyScheduler\Console;

use Beebmx\KirbyScheduler\Exceptions\FailedTasksException;
use Beebmx\KirbyScheduler\Facades\Schedule;
use Kirby\CLI\CLI;

final class ScheduleRunCommand
{
    /**
     * @throws FailedTasksException when tasks failed, so the Kirby CLI exits with a non-zero code
     */
    public function __invoke(CLI $cli): void
    {
        Schedule::run();

        if (! empty($failures = Schedule::failures())) {
            throw new FailedTasksException($failures);
        }
    }
}
