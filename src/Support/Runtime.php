<?php
declare(strict_types=1);

namespace CourseForge\Support;

use CourseForge\Security\Session;

/** Process-level switches for the endpoints that talk to slow third parties. */
final class Runtime
{
    private static bool $long = false;

    /**
     * Marks the current request as long-running.
     *
     *  - releases the session lock  → concurrent generations really run in parallel
     *  - removes the PHP time limit → a generation may take many minutes
     *  - keeps running on abort     → the result is stored even if the tab closes
     *
     * Must be called AFTER the CSRF and auth checks and BEFORE any $_SESSION write.
     */
    public static function beginLongRequest(): void
    {
        if (self::$long) {
            return;
        }
        self::$long = true;

        LateAnswer::open();
        Session::release();
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        @ini_set('default_socket_timeout', '-1');
        ignore_user_abort(true);
    }

    /** How often those who hold something say so while they wait for somebody else. */
    private const PULSE_SECONDS = 10;

    /** @var array<int,callable():mixed> what is done to say "still here", the outermost first */
    private static array $holders = [];
    private static int $pulsed = 0;

    /**
     * Runs something that can take long, and has $say called every few seconds
     * in the meantime.
     *
     * A worker's slot, the page it has in hand and the chapter it is planning
     * are held by leases, because a process can vanish without a word. A lease
     * that has to outlast the longest answer a provider may take holds
     * everybody up for just as long when its process is gone. One that is
     * renewed while the answer is waited for can be short.
     *
     * @template T
     * @param callable():mixed $say
     * @param callable():T $body
     * @return T
     */
    public static function keepAlive(callable $say, callable $body): mixed
    {
        self::$holders[] = $say;
        try {
            return $body();
        } finally {
            array_pop(self::$holders);
        }
    }

    /** The same until the request ends. @param callable():mixed $say */
    public static function whileWaiting(callable $say): void
    {
        array_unshift(self::$holders, $say);
    }

    /**
     * Called wherever something is waited for, as often as that likes: once a
     * second out of a running request - see Http - and in every waiting loop.
     *
     * @param bool $now without looking when it was last done, between two steps
     */
    public static function pulse(bool $now = false): void
    {
        if (self::$holders === [] || (!$now && time() - self::$pulsed < self::PULSE_SECONDS)) {
            return;
        }
        self::$pulsed = time();
        foreach (self::$holders as $say) {
            try {
                $say();
            } catch (\Throwable $e) {
                self::log('pulse', $e); // a lease that could not be renewed ends by itself
            }
        }
    }

    public static function isLongRequest(): bool
    {
        return self::$long;
    }

    public static function debug(): bool
    {
        try {
            return Config::bool('app.debug');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function log(string $context, \Throwable $e): void
    {
        error_log(sprintf(
            '[CourseForge][%s] %s: %s in %s:%d',
            $context,
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));
    }
}
