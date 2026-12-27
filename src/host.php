<?php
/**
 * What a hosting company may have switched off.
 *
 * `disable_functions` takes a function out of PHP altogether. Since PHP 8 a
 * call to one is an Error that no `@` can quieten, so a single name on that
 * list - set_time_limit is on many - turned into a 500 on the scheduler, on
 * every update, on the model list and on the security check, and with the
 * security check gone no API key could ever be stored.
 *
 * None of these is needed for CourseForge to work: each asks the host for
 * something it may refuse. So where one is missing it is declared here, and
 * answers what the real one answers when it is refused. Where PHP has the
 * function, none of this runs.
 *
 * Loaded by bootstrap.php before anything else, in the global namespace, which
 * is where a call from inside CourseForge's namespace falls back to.
 */
declare(strict_types=1);

if (!function_exists('set_time_limit')) {
    function set_time_limit(int $seconds): bool
    {
        return false;
    }
}

if (!function_exists('ignore_user_abort')) {
    function ignore_user_abort(?bool $enable = null): int
    {
        return 0;
    }
}

if (!function_exists('ini_set')) {
    function ini_set(string $option, mixed $value): string|false
    {
        return false;
    }
}

if (!function_exists('ini_get')) {
    function ini_get(string $option): string|false
    {
        return false;
    }
}

if (!function_exists('ini_get_all')) {
    /** @return array<string,mixed>|false */
    function ini_get_all(?string $extension = null, bool $details = true): array|false
    {
        return false;
    }
}

if (!function_exists('getenv')) {
    /** @return array<string,string>|string|false */
    function getenv(?string $name = null, bool $local_only = false): array|string|false
    {
        // Where SetEnv and fastcgi_param arrive as well, which is how
        // COURSEFORGE_DATA_DIR reaches an installation in the first place.
        if ($name === null) {
            return array_filter($_SERVER + $_ENV, 'is_string');
        }
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? false;
        return is_string($value) ? $value : false;
    }
}

if (!function_exists('disk_free_space')) {
    function disk_free_space(string $directory): float|false
    {
        return false;
    }
}

if (!function_exists('chmod')) {
    function chmod(string $filename, int $permissions): bool
    {
        return false;
    }
}

if (!function_exists('error_log')) {
    function error_log(string $message, int $message_type = 0, ?string $destination = null, ?string $additional_headers = null): bool
    {
        return false;
    }
}

if (!function_exists('sys_get_temp_dir')) {
    function sys_get_temp_dir(): string
    {
        return defined('CF_DATA') ? (string)constant('CF_DATA') : '/tmp';
    }
}
