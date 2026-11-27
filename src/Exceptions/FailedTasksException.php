<?php

declare(strict_types=1);

namespace Beebmx\KirbyScheduler\Exceptions;

use Illuminate\Console\Events\ScheduledTaskFailed;
use RuntimeException;

/**
 * Thrown by `schedule:run` when tasks failed, so the Kirby CLI
 * exits with a non-zero code (useful for cron monitoring)
 */
final class FailedTasksException extends RuntimeException
{
    /**
     * @param  ScheduledTaskFailed[]  $failures
     */
    public function __construct(public readonly array $failures)
    {
        $count = count($failures);

        parent::__construct(sprintf(
            '%d scheduled %s failed.',
            $count,
            $count === 1 ? 'task' : 'tasks',
        ));
    }
}
