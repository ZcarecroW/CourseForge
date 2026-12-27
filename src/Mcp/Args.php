<?php
declare(strict_types=1);

namespace CourseForge\Mcp;

use CourseForge\Support\HttpException;

/**
 * Reading a tool call's arguments, with the same discipline as the HTTP API.
 *
 * A model is a client like any other and gets things wrong in the same ways: a
 * number as a string, a missing required field, an array where a string was
 * expected. Every accessor either returns the promised type or throws, and the
 * message it throws is written for the model to read and correct - "course_id
 * is required and must be a whole number" tells it what to do next, where
 * "invalid argument" does not.
 */
final class Args
{
    /** @param array<string,mixed> $args */
    public function __construct(private readonly array $args)
    {
    }

    /** @param array<string,mixed> $args */
    public static function of(array $args): self
    {
        return new self($args);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->args) && $this->args[$key] !== null;
    }

    /** @return array<string,mixed> */
    public function all(): array
    {
        return $this->args;
    }

    public function id(string $key = 'course_id'): int
    {
        $value = $this->args[$key] ?? null;
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && preg_match('/^\d+$/', trim($value)) === 1 && (int)$value > 0) {
            return (int)$value;
        }
        throw HttpException::unprocessable($key . ' is required and must be a positive whole number.');
    }

    public function optionalId(string $key): ?int
    {
        return $this->has($key) ? $this->id($key) : null;
    }

    public function str(string $key, string $default = ''): string
    {
        $value = $this->args[$key] ?? null;
        if ($value === null) {
            return $default;
        }
        if (!is_scalar($value)) {
            throw HttpException::unprocessable($key . ' must be text.');
        }
        return trim((string)$value);
    }

    /** Whitespace preserved: Markdown, prompts and passwords all need it. */
    public function raw(string $key, string $default = ''): string
    {
        $value = $this->args[$key] ?? null;
        if ($value === null) {
            return $default;
        }
        if (!is_scalar($value)) {
            throw HttpException::unprocessable($key . ' must be text.');
        }
        return (string)$value;
    }

    public function requiredStr(string $key): string
    {
        $value = $this->str($key);
        if ($value === '') {
            throw HttpException::unprocessable($key . ' is required.');
        }
        return $value;
    }

    public function requiredRaw(string $key): string
    {
        $value = $this->raw($key);
        if (trim($value) === '') {
            throw HttpException::unprocessable($key . ' is required and must not be empty.');
        }
        return $value;
    }

    public function bool(string $key, bool $default = false): bool
    {
        if (!$this->has($key)) {
            return $default;
        }
        // Not taken for the default: "preview": "only" would otherwise write.
        $value = $this->args[$key];
        return (is_scalar($value) ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null)
            ?? throw HttpException::unprocessable($key . ' must be true or false.');
    }

    public function int(string $key, int $default): int
    {
        $value = $this->args[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }
        return self::isWhole($value) ? (int)$value : throw HttpException::unprocessable($key . ' must be a whole number.');
    }

    public function intOrNull(string $key): ?int
    {
        $value = $this->args[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!self::isWhole($value)) {
            throw HttpException::unprocessable($key . ' must be a whole number.');
        }
        return (int)$value;
    }

    /**
     * Whether a value is a whole number, which is what the refusal promises.
     *
     * (int) truncates, so 2.9 used to be accepted as 2 - a client that computed
     * an id wrongly addressed a different course instead of being told. The
     * message always said "must be a whole number"; this is what makes it true.
     *
     * INF is excluded because is_numeric accepts it and (int) turns it into
     * nonsense, and a JSON number of 1e400 decodes to exactly that.
     */
    public static function isWhole(mixed $value): bool
    {
        if (!is_numeric($value) || !is_finite((float)$value)) {
            return false;
        }
        $number = (float)$value;
        if ($number !== floor($number)) {
            return false;
        }

        // Whole is not enough: 1e308 is a whole number and casting it to an int
        // is not representable, which PHP warns about and then does anyway.
        return $number >= (float)PHP_INT_MIN && $number <= (float)PHP_INT_MAX;
    }

    /** @param string[] $allowed */
    public function enum(string $key, array $allowed, string $default): string
    {
        $value = strtolower($this->str($key, $default));
        if ($value === '') {
            $value = $default;
        }
        if (!in_array($value, $allowed, true)) {
            throw HttpException::unprocessable(
                $key . ' must be one of: ' . implode(', ', $allowed) . '.'
            );
        }
        return $value;
    }

    /** @return array<int,int> */
    public function ids(string $key): array
    {
        $value = $this->args[$key] ?? [];
        if (!is_array($value)) {
            throw HttpException::unprocessable($key . ' must be a list of whole numbers.');
        }
        $out = [];
        foreach ($value as $item) {
            // isWhole, not is_numeric: 12.3 is numeric, and casting it gave 12
            // - a different page id, accepted in silence. This is the argument
            // start_run takes to say which pages to write, so the cost of that
            // rounding is the wrong page regenerated over the top of text
            // somebody already had.
            if (!self::isWhole($item) || (int)$item <= 0) {
                throw HttpException::unprocessable($key . ' must hold positive whole numbers only.');
            }
            $out[] = (int)$item;
        }
        return array_values(array_unique($out));
    }

    /** @return array<string,mixed> */
    public function object(string $key): array
    {
        $value = $this->args[$key] ?? [];
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            throw HttpException::unprocessable($key . ' must be an object.');
        }
        return $value;
    }

    /**
     * A list of objects, refused rather than coerced.
     *
     * An object where a list belongs, or a string where an object belongs, is a
     * client that has misread the schema; taking the first reading that happens
     * to work would write something nobody asked for. `set_publish_targets`
     * rewrites where a course publishes, so it is worth saying no to.
     *
     * @return array<int,array<string,mixed>>
     */
    public function objects(string $key): array
    {
        $value = $this->args[$key] ?? [];
        if ($value === null) {
            return [];
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw HttpException::unprocessable($key . ' must be a list of objects.');
        }
        foreach ($value as $item) {
            if (!is_array($item)) {
                throw HttpException::unprocessable($key . ' must hold objects only.');
            }
        }
        return array_values($value);
    }

    /** @return array<int,string> */
    public function strings(string $key): array
    {
        $value = $this->args[$key] ?? [];
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            throw HttpException::unprocessable($key . ' must be a list of strings.');
        }
        return array_values(array_filter(array_map(
            static fn(mixed $v): string => is_scalar($v) ? trim((string)$v) : '',
            $value
        ), static fn(string $v): bool => $v !== ''));
    }
}
