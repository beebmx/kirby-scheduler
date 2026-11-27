<?php

declare(strict_types=1);

namespace Beebmx\KirbyScheduler\Support;

/**
 * Laravel passes its log context (`illuminate/log`) to the process of
 * every scheduled shell command. Since `illuminate/log` isn't required,
 * this empty context takes its place.
 */
final class EmptyContext
{
    public function dehydrate(): ?array
    {
        return null;
    }
}
