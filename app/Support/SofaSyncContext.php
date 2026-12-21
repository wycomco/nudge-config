<?php

namespace App\Support;

/**
 * Tells model events and the audit log that the current writes come from the
 * SOFA sync, not from an admin editing a record (even when an admin started the
 * sync in the panel).
 */
final class SofaSyncContext
{
    private static bool $running = false;

    public static function isRunning(): bool
    {
        return self::$running;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(callable $callback): mixed
    {
        $previous = self::$running;
        self::$running = true;

        try {
            return $callback();
        } finally {
            self::$running = $previous;
        }
    }
}
