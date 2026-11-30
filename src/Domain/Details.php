<?php
declare(strict_types=1);

namespace CourseForge\Domain;

use CourseForge\Support\Config;
use CourseForge\Support\HttpException;

/**
 * Content details: what a generated page is made of.
 *
 * Two kinds of setting, one inheritance rule:
 *
 *   features  tri-state   -1 = off, 0 = inherit, 1 = on
 *   params    nullable    null / '' = inherit, anything else = own value
 *
 * The chain is  config default → course → chapter → page,  and the value that
 * wins is the one closest to the page. Only deviations are stored, so a course
 * with nothing overridden carries an empty settings object.
 */
final class Details
{
    public const INHERIT = 0;
    public const ON = 1;
    public const OFF = -1;

    /** @var array{features:array<string,array<string,mixed>>,params:array<string,array<string,mixed>>}|null */
    private static ?array $catalogue = null;

    /** The configuration generation $catalogue was read out of. See Config::revision(). */
    private static int $revision = -1;

    /**
     * The catalogue from config.json, normalised and ordered.
     *
     * @return array{features:array<string,array<string,mixed>>,params:array<string,array<string,mixed>>}
     */
    public static function catalogue(): array
    {
        // Rebuilt when the configuration has been written since, because the
        // defaults in here are now editable from the Settings screen and a
        // request that changes one goes on to read it back.
        if (self::$catalogue !== null && self::$revision === Config::revision()) {
            return self::$catalogue;
        }
        self::$revision = Config::revision();

        $features = [];
        foreach ((array)Config::get('details.features', []) as $key => $spec) {
            if (!is_array($spec)) {
                continue;
            }
            $features[(string)$key] = [
                'key' => (string)$key,
                'order' => (int)($spec['order'] ?? 999),
                'icon' => (string)($spec['icon'] ?? 'check'),
                'label' => (string)($spec['label'] ?? $key),
                'description' => (string)($spec['description'] ?? ''),
                'default' => filter_var($spec['default'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }
        uasort($features, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);

        $params = [];
        foreach ((array)Config::get('details.params', []) as $key => $spec) {
            if (!is_array($spec)) {
                continue;
            }
            $type = (string)($spec['type'] ?? 'int') === 'text' ? 'text' : 'int';
            $params[(string)$key] = [
                'key' => (string)$key,
                'order' => (int)($spec['order'] ?? 999),
                'label' => (string)($spec['label'] ?? $key),
                'description' => (string)($spec['description'] ?? ''),
                'unit' => (string)($spec['unit'] ?? ''),
                'type' => $type,
                'min' => (int)($spec['min'] ?? 0),
                'max' => (int)($spec['max'] ?? 1000000),
                'step' => max(1, (int)($spec['step'] ?? 1)),
                'default' => $type === 'text' ? (string)($spec['default'] ?? '') : (int)($spec['default'] ?? 0),
            ];
        }
        uasort($params, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);

        return self::$catalogue = ['features' => $features, 'params' => $params];
    }

    /**
     * Whether a Minimum length and a Maximum length contradict each other.
     *
     * Asked at three heights now - a course, chapter or page through
     * DetailTools, the installation-wide baseline through the Settings screen,
     * and the browser's own warning - so the rule lives here rather than three
     * times. Each caller keeps its own wording, because "every page here" and
     * "every page of every course" are different sentences about the same
     * arithmetic.
     *
     * Zero is not a bound. It means "leave the length to the model", so a pair
     * is only in conflict when both ends are actually set.
     */
    public static function lengthsCross(int $min, int $max): bool
    {
        return $min > 0 && $max > 0 && $min > $max;
    }

    /** @return string[] */
    public static function featureKeys(): array
    {
        return array_keys(self::catalogue()['features']);
    }

    /**
     * The bottom of the chain: whatever config.json declares.
     *
     * @return array{features:array<string,bool>,params:array<string,int|string>}
     */
    public static function baseline(): array
    {
        $catalogue = self::catalogue();
        return [
            'features' => array_map(static fn(array $f): bool => (bool)$f['default'], $catalogue['features']),
            'params' => array_map(static fn(array $p): int|string => $p['default'], $catalogue['params']),
        ];
    }

    /**
     * Reads a stored settings column into the canonical shape, dropping
     * anything the catalogue no longer knows about.
     *
     * @return array{features:array<string,int>,params:array<string,int|string>}
     */
    public static function decode(?string $json): array
    {
        $raw = json_decode((string)($json ?? ''), true);
        return self::normalise(is_array($raw) ? $raw : []);
    }

    /**
     * @param array<string,mixed> $raw
     * @return array{features:array<string,int>,params:array<string,int|string>}
     */
    public static function normalise(array $raw): array
    {
        $catalogue = self::catalogue();

        $features = [];
        foreach ((array)($raw['features'] ?? []) as $key => $state) {
            if (!isset($catalogue['features'][$key])) {
                continue;
            }
            $state = self::triState($state);
            if ($state !== self::INHERIT) {
                $features[(string)$key] = $state > 0 ? self::ON : self::OFF;
            }
        }

        $params = [];
        foreach ((array)($raw['params'] ?? []) as $key => $value) {
            if (!isset($catalogue['params'][$key]) || $value === null) {
                continue;
            }
            $spec = $catalogue['params'][$key];
            if ($spec['type'] === 'text') {
                $text = trim((string)$value);
                if ($text !== '') {
                    $params[(string)$key] = $text;
                }
                continue;
            }
            if (!is_numeric($value) || !is_finite((float)$value)) {
                continue;
            }
            $params[(string)$key] = self::clamp($value, $spec);
        }

        return ['features' => $features, 'params' => $params];
    }

    /** @param array{features:array<string,int>,params:array<string,int|string>} $settings */
    public static function encode(array $settings): string
    {
        $clean = array_filter([
            'features' => $settings['features'] ?? [],
            'params' => $settings['params'] ?? [],
        ], static fn(array $group): bool => $group !== []);

        return json_encode($clean === [] ? new \stdClass() : $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    /**
     * Merges an incoming partial patch into stored settings.
     * A feature sent as 0, or a param sent as null / '', means "inherit again".
     *
     * @param array{features:array<string,int>,params:array<string,int|string>} $current
     * @param array<string,mixed> $features
     * @param array<string,mixed> $params
     * @return array{features:array<string,int>,params:array<string,int|string>}
     */
    public static function patch(array $current, array $features, array $params): array
    {
        $catalogue = self::catalogue();

        foreach ($features as $key => $state) {
            if (!isset($catalogue['features'][$key])) {
                continue;
            }
            // An array cast to int is 1, which would have quietly switched the
            // feature on. A tri-state has three legal answers and none of them
            // is a list.
            if (!is_scalar($state) && $state !== null) {
                throw HttpException::unprocessable(
                    'The feature "' . $key . '" must be -1 (off), 0 (inherit) or 1 (on), not a list or an object.'
                );
            }
            $state = self::triState($state);
            if ($state === self::INHERIT) {
                unset($current['features'][$key]);
            } else {
                $current['features'][$key] = $state > 0 ? self::ON : self::OFF;
            }
        }

        foreach ($params as $key => $value) {
            if (!isset($catalogue['params'][$key])) {
                continue;
            }
            if ($value === null || (is_string($value) && trim($value) === '')) {
                unset($current['params'][$key]);
                continue;
            }
            // Casting a list to a string is a warning, which the front
            // controller turns into a 500 - an unhelpful answer to input that is
            // merely wrong. The numeric branch below would have been quieter and
            // worse: is_numeric() is false for a list, so the value would have
            // been dropped without a word.
            if (!is_scalar($value)) {
                throw HttpException::unprocessable(
                    'The value "' . $key . '" must be a number or a piece of text, not a list or an object.'
                );
            }
            $spec = $catalogue['params'][$key];
            if ($spec['type'] === 'text') {
                $current['params'][$key] = trim((string)$value);
                continue;
            }
            // is_finite as well as is_numeric: INF and NAN are both numeric
            // and neither can be cast to an integer. Clamping is the right
            // answer for a number that is merely too big, and INF is what a
            // JSON body's 1e400 becomes.
            if (is_numeric($value) && is_finite((float)$value)) {
                $current['params'][$key] = self::clamp($value, $spec);
            }
        }

        return self::normalise($current);
    }

    /**
     * A number clamped into a parameter's range, and only then made an int.
     *
     * The order is the point. Casting first is what the clamp used to do, and
     * from PHP 8.5 on (int) of a float outside the integer range - 1e20 is a
     * perfectly good JSON number - is a warning, which the front controller
     * turns into a 500 for input that merely needed clamping. On 8.1 the same
     * cast was silent and wrapped round, so -1e20 could land anywhere. Clamped
     * as a float the value is always inside the range, and the cast is exact.
     *
     * @param array<string,mixed> $spec
     */
    private static function clamp(mixed $value, array $spec): int
    {
        return (int)max((float)$spec['min'], min((float)$spec['max'], (float)$value));
    }

    /**
     * A feature's tri-state out of whatever number arrived: what (int) made of
     * it, clamped to -1, 0 or 1 - only the sign was ever read. A float, or a
     * numeric string, is compared rather than cast, for the reason clamp()
     * gives: (int)1e20 is a warning, and a warning is a 500.
     */
    private static function triState(mixed $state): int
    {
        if (is_float($state) || (is_string($state) && is_numeric($state))) {
            $number = (float)$state;
            return $number >= 1 ? self::ON : ($number <= -1 ? self::OFF : self::INHERIT);
        }
        return max(self::OFF, min(self::ON, (int)$state));
    }

    /**
     * Resolves the whole chain. Pass the ancestors in order, closest last.
     *
     * @param array{features:array<string,int>,params:array<string,int|string>} ...$chain
     * @return array{features:array<string,bool>,params:array<string,int|string>}
     */
    public static function resolve(array ...$chain): array
    {
        $resolved = self::baseline();

        foreach ($chain as $level) {
            foreach ((array)($level['features'] ?? []) as $key => $state) {
                if ((int)$state !== self::INHERIT && array_key_exists($key, $resolved['features'])) {
                    $resolved['features'][$key] = (int)$state === self::ON;
                }
            }
            foreach ((array)($level['params'] ?? []) as $key => $value) {
                if ($value !== null && $value !== '' && array_key_exists($key, $resolved['params'])) {
                    $resolved['params'][$key] = $value;
                }
            }
        }

        return $resolved;
    }

    /**
     * The three views one editor row needs: what this level stores, what it
     * would get without those overrides, and what actually applies.
     *
     * @param array{features:array<string,int>,params:array<string,int|string>} $own
     * @param array{features:array<string,int>,params:array<string,int|string>} ...$ancestors
     * @return array{
     *   own:array{features:array<string,int>,params:array<string,int|string>},
     *   inherited:array{features:array<string,bool>,params:array<string,int|string>},
     *   effective:array{features:array<string,bool>,params:array<string,int|string>}
     * }
     */
    public static function describe(array $own, array ...$ancestors): array
    {
        return [
            'own' => $own,
            'inherited' => self::resolve(...$ancestors),
            'effective' => self::resolve(...$ancestors, ...[$own]),
        ];
    }

    /** Test seam – forget the cached catalogue. */
    public static function flush(): void
    {
        self::$catalogue = null;
    }
}
