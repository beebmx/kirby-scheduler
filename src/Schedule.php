<?php

declare(strict_types=1);

namespace Beebmx\KirbyScheduler;

use BadMethodCallException;
use Beebmx\KirbyBlade\Template;
use Beebmx\KirbyScheduler\Cache\Manager;
use Beebmx\KirbyScheduler\Enums\Process;
use Beebmx\KirbyScheduler\Exceptions\Handler;
use Beebmx\KirbyScheduler\Support\EmptyContext;
use Closure;
use Illuminate\Cache\Repository;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Application as Console;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\OutputStyle;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\PendingEventAttributes;
use Illuminate\Console\Scheduling\Schedule as LaravelSchedule;
use Illuminate\Console\Scheduling\ScheduleListCommand;
use Illuminate\Console\Scheduling\ScheduleRunCommand;
use Illuminate\Console\Scheduling\ScheduleTestCommand;
use Illuminate\Console\View\Components\Factory;
use Illuminate\Container\Container;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Container\Container as ContainerContract;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Kirby\Cms\App as Kirby;
use Kirby\Filesystem\F;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

final class Schedule
{
    protected Container $container;

    protected LaravelSchedule $schedule;

    protected static ?Schedule $instance;

    protected Process $status = Process::READY;

    /**
     * @var ScheduledTaskFailed[]
     */
    protected array $failures = [];

    /**
     * Whether the tasks from the `schedule` and `tasks` options are loaded.
     */
    protected bool $prepared = false;

    public function __construct()
    {
        $this->setup();
    }

    protected function setup(): void
    {
        $this->container = $this->getInstance();

        $this->bootBlade();

        $this->container->instance('app', $this->container);

        // Like Laravel, the container resolves itself (task callbacks like `onSuccess` need it)
        $this->container->instance(Container::class, $this->container);
        $this->container->instance(ContainerContract::class, $this->container);

        $this->setConfig();

        $this->container->bind(ExceptionHandler::class, Handler::class);

        $this->container->singleton(Dispatcher::class, function (Container $container) {
            return new \Illuminate\Events\Dispatcher($container);
        });

        $this->container->make(Dispatcher::class)->listen(ScheduledTaskFailed::class, function (ScheduledTaskFailed $failure): void {
            $this->failures[] = $failure;

            Kirby::instance()->trigger('beebmx.scheduler.task:failed', [
                'task' => $failure->task,
                'exception' => $failure->exception,
            ]);
        });

        if (! $this->container->bound('files')) {
            $this->container->instance('files', new Filesystem);
        }

        // Shell commands need Laravel's log context, which is only available with `illuminate/log`
        if (! class_exists('Illuminate\\Log\\Context\\Repository')) {
            $this->container->bindIf('Illuminate\\Log\\Context\\Repository', fn (): EmptyContext => new EmptyContext);
        }

        $this->container->singleton(CacheFactory::class, function (Container $container) {
            return new Manager($container);
        });

        $this->container->singleton(Cache::class, function (Container $container) {
            return new Repository($container->make(CacheFactory::class)->driver()->getStore());
        });

        $this->container->singleton(LaravelSchedule::class, function (): LaravelSchedule {
            return tap(new LaravelSchedule(Kirby::instance()->option('beebmx.scheduler.timezone', 'UTC')), function (LaravelSchedule $schedule): void {
                $schedule->useCache('file');
            });
        });

        $this->schedule = $this->container->make(LaravelSchedule::class);
    }

    /**
     * Run the scheduled commands.
     *
     * The output is printed, unless an output is given.
     */
    public function run(?OutputInterface $output = null): void
    {
        $this->prepare();

        $this->status = Process::STARTED;
        $this->failures = [];
        $this->resetCallbackExceptions();

        $scheduler = new ScheduleRunCommand;

        $scheduler->setLaravel(Application::getInstance());
        $input = new ArrayInput([]);
        $buffer = new BufferedOutput;

        try {
            Kirby::instance()->trigger('beebmx.scheduler.run:before');

            $scheduler->run($input, $buffer);
        } finally {
            $this->writeFailures($input, $buffer);

            $content = $buffer->fetch();

            Kirby::instance()->trigger('beebmx.scheduler.run:after', [
                'failures' => $this->failures,
                'output' => $content,
            ]);

            $this->status = Process::TERMINATED;

            $this->write($content, $output);
        }
    }

    /**
     * Get the tasks that failed in the last run.
     *
     * @return ScheduledTaskFailed[]
     */
    public function failures(): array
    {
        return $this->failures;
    }

    /**
     * Before Laravel 13.36, a callback task keeps the exception of its last
     * failure, so it would fail on every following run of the same process
     * (like `schedule:work`), even after it succeeds.
     */
    protected function resetCallbackExceptions(): void
    {
        foreach ($this->events() as $event) {
            if ($event instanceof CallbackEvent && property_exists($event, 'exception')) {
                (fn () => $this->exception = null)->call($event);
            }
        }
    }

    /**
     * Failed tasks don't stop the run, so they're listed after it.
     */
    protected function writeFailures(ArrayInput $input, BufferedOutput $output): void
    {
        if (empty($this->failures)) {
            return;
        }

        $components = new Factory(new OutputStyle($input, $output));

        foreach ($this->failures as $failure) {
            $components->error(sprintf(
                'Scheduled task [%s] failed: %s',
                $failure->task->getSummaryForDisplay(),
                $failure->exception->getMessage(),
            ));
        }
    }

    /**
     * List the scheduled commands.
     *
     * The output is printed, unless an output is given.
     */
    public function list(?OutputInterface $output = null): void
    {
        $this->prepare();

        $list = new ScheduleListCommand;

        $list->setLaravel(Application::getInstance());
        $input = new ArrayInput([
            '--timezone' => Kirby::instance()->option('beebmx.scheduler.timezone', 'UTC'),
        ]);

        $buffer = new BufferedOutput;

        $list->run($input, $buffer);

        $this->write($buffer->fetch(), $output);
    }

    /**
     * Run a scheduled command by its name, even when it's not due.
     *
     * The output is printed, unless an output is given.
     */
    public function test(string $command, ?OutputInterface $output = null): void
    {
        $this->prepare();

        $this->resetCallbackExceptions();

        $test = new ScheduleTestCommand;

        $test->setLaravel(Application::getInstance());
        $input = new ArrayInput([
            '--name' => $command,
        ]);

        $buffer = new BufferedOutput;

        try {
            $test->run($input, $buffer);
        } finally {
            $this->write($buffer->fetch(), $output);
        }
    }

    /**
     * Prints the content (like 1.x), or writes it in the given output.
     */
    protected function write(string $content, ?OutputInterface $output): void
    {
        if ($output === null) {
            echo PHP_EOL.$content;

            return;
        }

        $output->write($content);
    }

    public function formatCommandString(string $command): string
    {
        return sprintf('%s %s', Console::phpBinary(), $command);
    }

    /**
     * Get all the events on the schedule.
     *
     * @return Event[]
     */
    public function events(): array
    {
        $this->prepare();

        return $this->schedule->events();
    }

    /**
     * Get all the events on the schedule that are due.
     */
    public function dueEvents(): Collection
    {
        $this->prepare();

        return $this->schedule->dueEvents($this->container);
    }

    /**
     * Add a new callback event to the schedule.
     */
    public function call(string|callable $callback, array $parameters = []): CallbackEvent
    {
        return $this->schedule->call($callback, $parameters);
    }

    /**
     * Add a new command event to the schedule.
     */
    public function exec(string $command, array $parameters = []): Event
    {
        return $this->schedule->exec($command, $parameters);
    }

    /**
     * Create new schedule group.
     *
     * @throws RuntimeException
     */
    public function group(Closure $events): void
    {
        $this->schedule->group($events);
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function scheduler(): LaravelSchedule
    {
        return $this->schedule;
    }

    public function isReady(): bool
    {
        return $this->status === Process::READY;
    }

    public function isRunning(): bool
    {
        return $this->status === Process::STARTED;
    }

    public function isStarted(): bool
    {
        return $this->status !== Process::READY;
    }

    public function isTerminated(): bool
    {
        return $this->status === Process::TERMINATED;
    }

    /**
     * Get the current instance of the Schedule.
     */
    public static function instance(): self
    {
        return self::$instance ??= new self;
    }

    /**
     * Destroy the current instance of the Schedule.
     */
    public static function destroy(): void
    {
        self::$instance = null;
        Application::getInstance()->flush();

        // The container is shared with KirbyBlade, so it must boot again
        if (method_exists('Beebmx\\KirbyBlade\\Template', 'flush')) {
            Template::flush();
        }
    }

    /**
     * Loads the tasks from the `schedule` and `tasks` options, only once,
     * even when other tasks were added before.
     */
    protected function prepare(): self
    {
        if ($this->prepared) {
            return $this;
        }

        $this->prepared = true;

        $this
            ->setCallback()
            ->setPathTasks();

        return $this;
    }

    protected function setCallback(): self
    {
        $schedule = Kirby::instance()->option('beebmx.scheduler.schedule');

        if (is_callable($schedule)) {
            $schedule($this);
        }

        return $this;
    }

    protected function setPathTasks(): self
    {
        $tasks = Kirby::instance()->option('beebmx.scheduler.tasks');

        if (is_string($tasks) && realpath($tasks) !== false && F::exists($tasks)) {
            require realpath($tasks);
        }

        return $this;
    }

    /**
     * Dynamically handle calls into the schedule instance.
     *
     * @return mixed
     */
    public function __call(string $method, array $parameters)
    {
        if (method_exists(PendingEventAttributes::class, $method)) {
            return $this->schedule->$method(...$parameters);
        }

        throw new BadMethodCallException(sprintf(
            'Method %s::%s does not exist.', self::class, $method
        ));
    }

    /**
     * Every Illuminate container shares the same global instance,
     * so it's replaced when it isn't the expected application
     * (like a plain container created by another package).
     */
    protected function getInstance(): Container
    {
        $application = $this->hasBlade()
            ? 'Beebmx\\KirbyBlade\\Application'
            : Application::class;

        $container = Container::getInstance();

        if (! $container instanceof $application) {
            Container::setInstance($container = new $application);
        }

        return $container;
    }

    protected function hasBlade(): bool
    {
        return class_exists('Beebmx\\KirbyBlade\\Application');
    }

    /**
     * KirbyBlade is only in use when its plugin is loaded,
     * having its classes autoloaded is not enough.
     */
    protected function isBladeLoaded(): bool
    {
        return $this->hasBlade()
            && Kirby::instance()->plugin('beebmx/kirby-blade') !== null;
    }

    /**
     * When KirbyBlade is loaded, both plugins share the same container,
     * so Blade must register its own bindings (like `config`) before the
     * scheduler adds its own.
     *
     * With the `bootstrap` option enabled (the default), Blade is already
     * booted, so this does nothing. With it disabled, Blade couldn't boot
     * after the scheduler, so it's booted here.
     */
    protected function bootBlade(): void
    {
        if ($this->isBladeLoaded() && method_exists('Beebmx\\KirbyBlade\\Template', 'boot')) {
            Template::boot();
        }
    }

    /**
     * Merges the scheduler cache configuration into the container
     * configuration, keeping any previous configuration (like KirbyBlade's).
     */
    protected function setConfig(): void
    {
        $config = $this->container->bound('config')
            ? $this->container->make('config')
            : new Config;

        $config->set('cache', [
            'default' => 'array',
            'stores' => [
                'array' => [
                    'driver' => 'array',
                ],
                'file' => [
                    'driver' => 'file',
                    'path' => Kirby::instance()->root('cache').'/schedule',
                    'lock_path' => Kirby::instance()->root('cache').'/schedule',
                ],
            ],
        ]);

        $this->container->instance('config', $config);
    }
}
