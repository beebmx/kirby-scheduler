<?php

namespace Tests\Fakes;

use Kirby\CLI\CLI as KirbyCli;

/**
 * Kirby CLI with fake arguments, which keeps the errors it prints
 * (Mockery can't mock the CLI because of its `__call()` signature)
 */
class Cli extends KirbyCli
{
    public array $errors = [];

    public function __construct(protected array $arguments = [])
    {
        parent::__construct();
    }

    public function arg(string $name)
    {
        return $this->arguments[$name] ?? null;
    }

    public function error(string $message): static
    {
        $this->errors[] = $message;

        return $this;
    }
}
