<?php

use Beebmx\KirbyScheduler\Schedule;

arch()->preset()->php();

arch()->preset()->security();

// Schedule uses protected methods, so it's checked below without that rule
arch()->preset()->strict()
    ->ignoring(['usleep', Schedule::class]);

arch('schedule')
    ->expect(Schedule::class)
    ->toBeFinal()
    ->not->toBeAbstract()
    ->toUseStrictTypes()
    ->toUseStrictEquality();

arch('globals')
    ->expect(['dd', 'dump', 'ray'])
    ->not->toBeUsed();

arch('app')
    ->expect('App\Actions')
    ->toBeInvokable();
