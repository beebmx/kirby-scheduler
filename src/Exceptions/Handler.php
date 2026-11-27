<?php

declare(strict_types=1);

namespace Beebmx\KirbyScheduler\Exceptions;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Throwable;

final class Handler implements ExceptionHandler
{
    public function shouldReport(Throwable $e): bool
    {
        return false;
    }

    /**
     * A failing task must not stop the remaining tasks, so it's not thrown.
     * The task is shown as `FAIL` in the scheduler output, and its
     * `onFailure` callbacks are called.
     */
    public function report(Throwable $e): void
    {
        //
    }

    public function render($request, Throwable $e)
    {
        throw $e;
    }

    /**
     * @throws Throwable
     */
    public function renderForConsole($output, Throwable $e): void
    {
        throw $e;
    }
}
