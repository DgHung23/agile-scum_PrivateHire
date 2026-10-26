<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Tiny event hub. Services raise an event (for example "booking.confirmed") after their
 * transaction commits; listeners in app/events.php send messages and similar side jobs.
 * A failing listener never undoes the business action.
 */
final class Events
{
    private static array $listeners = [];

    public static function listen(string $event, callable $listener): void
    {
        self::$listeners[$event][] = $listener;
    }

    public static function dispatch(string $event, ...$args): void
    {
        foreach (self::$listeners[$event] ?? [] as $listener) {
            try {
                $listener(...$args);
            } catch (\Throwable $e) {
                error_log("Listener for $event failed: " . $e->getMessage());
            }
        }
    }
}
