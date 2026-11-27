<?php

declare(strict_types=1);

namespace Beebmx\KirbyScheduler\Console;

use Illuminate\Support\Carbon;
use Kirby\CLI\CLI;
use Symfony\Component\Process\Process;

final class ScheduleWorkCommand
{
    /**
     * @param  string[]|null  $command  The command that runs the scheduler, `kirby schedule:run` by default
     */
    public function __construct(protected ?array $command = null) {}

    public function __invoke(CLI $cli): void
    {
        $cli->out('Running scheduled tasks.');

        $this->work();
    }

    /**
     * Runs the scheduler in a new process every minute (like Laravel), so every
     * run loads the latest configuration and tasks, without the state of the
     * previous runs. The output of each run is printed while it runs.
     *
     * @param  int|null  $runs  Stops after the given number of runs (forever by default)
     */
    public function work(?int $runs = null): void
    {
        $lastExecutionStartedAt = Carbon::now()->subMinutes(10);
        $executions = [];
        $started = 0;

        while ($runs === null || $started < $runs || ! empty($executions)) {
            usleep(100 * 1000);

            $due = Carbon::now()->second === 0
                && ! Carbon::now()->startOfMinute()->equalTo($lastExecutionStartedAt);

            if ($due && ($runs === null || $started < $runs)) {
                $executions[] = $execution = new Process($this->command());

                // Sub-minute tasks keep the scheduler running for the whole minute
                $execution->setTimeout(null);
                $execution->start();

                $lastExecutionStartedAt = Carbon::now()->startOfMinute();
                $started++;
            }

            foreach ($executions as $key => $execution) {
                $running = $execution->isRunning();

                echo ltrim($execution->getIncrementalOutput().$execution->getIncrementalErrorOutput(), "\n");

                if (! $running) {
                    unset($executions[$key]);
                }
            }
        }
    }

    /**
     * The command that runs the scheduler: the same Kirby CLI that runs this command.
     *
     * @return string[]
     */
    public function command(): array
    {
        return $this->command ?? [PHP_BINARY, $_SERVER['argv'][0] ?? 'kirby', 'schedule:run'];
    }
}
