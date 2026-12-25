<?php

namespace Castor;

use Castor\Attribute\AsTask;

/**
 * Builds the filters given to register_plugin() to keep only some tasks of a
 * plugin. A filter receives each task, and returns whether to keep it.
 *
 * The patterns match the full name of the task, like "qa:lint", before the
 * prefix of the plugin: "*" matches any characters, ":" included, like in
 * "qa:*".
 */
final class TaskFilter
{
    /**
     * Keeps the tasks matching one of the patterns.
     *
     * @return \Closure(AsTask): bool
     */
    public static function only(string ...$patterns): \Closure
    {
        return static fn (AsTask $task): bool => self::matches($task, $patterns);
    }

    /**
     * Keeps the tasks matching none of the patterns.
     *
     * @return \Closure(AsTask): bool
     */
    public static function except(string ...$patterns): \Closure
    {
        return static fn (AsTask $task): bool => !self::matches($task, $patterns);
    }

    /**
     * @param array<string> $patterns
     */
    private static function matches(AsTask $task, array $patterns): bool
    {
        $name = $task->namespace ? $task->namespace . ':' . $task->name : $task->name;

        foreach ($patterns as $pattern) {
            if (fnmatch($pattern, $name)) {
                return true;
            }
        }

        return false;
    }
}
