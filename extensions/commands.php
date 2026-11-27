<?php

use Beebmx\KirbyScheduler\Console\ScheduleListCommand;
use Beebmx\KirbyScheduler\Console\ScheduleRunCommand;
use Beebmx\KirbyScheduler\Console\ScheduleTestCommand;
use Beebmx\KirbyScheduler\Console\ScheduleWorkCommand;

return [
    'schedule:run' => [
        'description' => 'Run the scheduled commands',
        'command' => new ScheduleRunCommand,
    ],
    'schedule:work' => [
        'description' => 'Start the schedule worker',
        'command' => new ScheduleWorkCommand,
    ],
    'schedule:list' => [
        'description' => 'List all scheduled tasks',
        'command' => new ScheduleListCommand,
    ],
    'schedule:test' => [
        'description' => 'Run a scheduled command',
        'command' => new ScheduleTestCommand,
        'args' => [
            'name' => [
                'description' => 'The name of the command',
            ],
        ],
    ],
];
