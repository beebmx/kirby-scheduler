<?php

use Kirby\Filesystem\F;

/*
|--------------------------------------------------------------------------
| Plugin
|--------------------------------------------------------------------------
|
| The other tests build the plugin from `extensions/*.php`; these ones load
| it through `index.php`, like Kirby does (see `tests/Fixtures/plugin.php`).
|
*/

beforeEach(function () {
    F::remove(fixtures('tmp/plugin.txt'));
});

it('registers the plugin', function () {
    expect(loadPlugin()['plugin'])
        ->toBe('beebmx/scheduler');
});

it('registers the commands', function () {
    expect(loadPlugin()['commands'])
        ->toBe(['schedule:run', 'schedule:work', 'schedule:list', 'schedule:test']);
});

it('registers the default options', function () {
    expect(loadPlugin()['options'])
        ->toBe([
            'schedule' => null,
            'tasks' => null,
            'timezone' => 'UTC',
        ]);
});

it('runs the tasks file from the plugin options', function () {
    $plugin = loadPlugin([
        'beebmx.scheduler' => [
            'tasks' => fixtures('routes/plugin.php'),
            'timezone' => 'Europe/Berlin',
        ],
    ]);

    expect($plugin['options']['timezone'])
        ->toBe('Europe/Berlin')
        ->and($plugin['output'])
        ->toMatch('/Running \[plugin\.tasks\].*DONE/')
        ->and(F::read(fixtures('tmp/plugin.txt')))
        ->toBe('done');
});

it('ignores a tasks file that does not exist', function () {
    $plugin = loadPlugin([
        'beebmx.scheduler' => [
            'tasks' => fixtures('routes/missing.php'),
        ],
    ]);

    expect($plugin['output'])
        ->toContain('No scheduled commands are ready to run.');
});

afterEach(function () {
    F::remove(fixtures('tmp/plugin.txt'));
});
