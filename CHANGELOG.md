# Changelog

All notable changes to `Scheduler` will be documented in this file.

## 2.0.0 - 2026-11-27

- Added support for Kirby 6, keeping Kirby 4 and 5 support (`extra.kirby.compatible` is `^4.0 || ^5.0 || ^6.0`)
- Added support for PHP 8.6
- Added support for `illuminate/*` 13 (`^13.2`), keeping `illuminate/*` 12
- Added `guzzlehttp/guzzle` 8 support, keeping `guzzlehttp/guzzle` 7
- Added `illuminate/support` as a direct dependency
- Added compatibility with `beebmx/kirby-blade` 7.x
- Added Kirby Blade integration tests (`blade` group)
- Added a compatibility table to the README
- Fixed the scheduler overwriting the Kirby Blade configuration in the shared container
- Fixed Kirby Blade not booting after the scheduler when the `beebmx.kirby-blade.bootstrap` option is disabled
- Fixed Kirby Blade not rendering after `Schedule::destroy()`
- Fixed the scheduler using a plain Illuminate container when another package created it first
- Fixed shell commands (`exec`) failing because `illuminate/log` isn't installed
- Fixed `onSuccess` and `onFailure` task callbacks not being called
- Fixed `schedule:test` without a task name throwing a `TypeError` instead of showing an error
- Fixed a failed callback task failing on every following run of `schedule:work` (Laravel before 13.36)
- Added the missing `tasks` default option
- Added `Schedule::failures()` with the tasks that failed in the last run
- Changed failing tasks to no longer stop the run; they're listed after it
- Added the `beebmx.scheduler.task:failed` hook, with the failed `$task` and its `$exception`
- Added the `$failures` and `$output` arguments to the `beebmx.scheduler.run:after` hook
- Changed `schedule:run` to exit with a non-zero code when tasks failed (with Kirby CLI 2.x)
- Changed `schedule:work` to run `schedule:run` in a new process every minute, so it picks up configuration changes
- Changed the namespace to `Beebmx\KirbyScheduler`; `Beebmx\KirbScheduler` still works, but it's deprecated
- Added an optional output to `Schedule::run()`, `Schedule::list()` and `Schedule::test()`
- Fixed `Schedule::events()` and `Schedule::dueEvents()` not including the tasks from the options
- Fixed the tasks from the options not loading when other tasks were added first
- Changed `Application::runningUnitTests()` to return `false`
- Removed `mockery/mockery` and `spatie/ray` from the development dependencies
- Changed `Schedule` private methods to protected
- Fixed the Panel plugin name in the compiled `index.js`
- Changed the minimum PHP version to 8.4
- Changed the `test` script to disable Kirby's `e()` and `dump()` helpers with `auto_prepend_file`; the previous approach is available as `test-setup`
- Upgraded to `pestphp/pest` 5
- Upgraded to `kirbyup` 4 (Node.js 24+) and Vue 3
- Upgraded `getkirby/cli` to `^1.7 || ^2.1`
- Updated GitHub workflow with code style, PHP 8.4–8.6, Kirby 4/5, Kirby Blade and Panel build jobs

## 1.0.7 - 2025-11-05

- Fixed an error with Containers

## 1.0.6 - 2025-11-05

- Fixed an error with KirbyBlade namespace

## 1.0.5 - 2025-11-05

- Unified containers if KirbyBlade is installed

## 1.0.4 - 2025-11-05

- Added `terminating` and `terminate` methods to Application class
- Added strict types declaration

## 1.0.3 - 2025-10-14

- Fixed an issue with base_path

## 1.0.2 - 2025-10-08

- Remove running message for `schedule:run` command
- Added FUNDING file

## 1.0.1 - 2025-10-02

- Clean repository

## 1.0.0 - 2025-10-02

- Initial release
