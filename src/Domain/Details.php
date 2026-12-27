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
 *
 * One param is not like the others. `quality_level` names a bundle of answers
 * from `details.levels`, and the bundle goes in *under* everything anybody
 * decided by hand: above the shipped defaults, below the profile, the course,
 * the chapter and the page. So choosing a level never overwrites a decision,
 * and dropping a decision falls back to the level rather than to nothing. A
 * default the administrator changed on the Settings screen is a decision too,
 * and beats the level the same way.
 */
final class Details
{
    public const INHERIT = 0;
    public const ON = 1;
    public const OFF = -1;

    /** The param that names a bundle of answers rather than being one. */
    public const LEVEL = 'quality_level';

    /** What a course written before there were levels is on: nothing added. */
    public const LEVEL_CLASSIC = 'classic';

    /** What a page is made of, as against how it comes to be written. */
    public const GROUP_PAGE = 'page';
    public const GROUP_PROCESS = 'process';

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
                'group' => (string)($spec['group'] ?? self::GROUP_PAGE),
            ];
        }
        uasort($features, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);

        $params = [];
        foreach ((array)Config::get('details.params', []) as $key => $spec) {
            if (!is_array($spec)) {
                continue;
            }
            $type = in_array($spec['type'] ?? '', ['text', 'choice'], true) ? (string)$spec['type'] : 'int';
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
                'default' => $type === 'int' ? (int)($spec['default'] ?? 0) : (string)($spec['default'] ?? ''),
                'group' => (string)($spec['group'] ?? self::GROUP_PAGE),
                'options' => $type === 'choice'
                    ? ((string)$key === self::LEVEL ? self::levelOptions() : self::options((array)($spec['options'] ?? [])))
                    : [],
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

    /**
     * The quality levels, ordered: what each is called, what it costs in words
     * and which answers it brings - without the ones an administrator has
     * already given for every course on the Settings screen, which a level does
     * not overrule.
     *
     * @return array<string,array{key:string,order:int,label:string,description:string,cost:string,features:array<string,bool>,params:array<string,int|string>}>
     */
    public static function levels(): array
    {
        $levels = [];
        foreach ((array)Config::get('details.levels', []) as $key => $spec) {
            if (!is_array($spec)) {
                continue;
            }
            $levels[(string)$key] = [
                'key' => (string)$key,
                'order' => (int)($spec['order'] ?? 999),
                'label' => (string)($spec['label'] ?? $key),
                'description' => (string)($spec['description'] ?? ''),
                'cost' => (string)($spec['cost'] ?? ''),
                'features' => array_map(static fn(mixed $on): bool => (bool)$on, self::undecided('features', $spec)),
                'params' => self::undecided('params', $spec),
            ];
        }
        uasort($levels, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);
        return $levels;
    }

    /** @param array<string,mixed> $spec @return array<string,mixed> */
    private static function undecided(string $group, array $spec): array
    {
        return array_filter(
            (array)($spec[$group] ?? []),
            static fn(string $key): bool => !Config::isOverridden('details.' . $group . '.' . $key . '.default'),
            ARRAY_FILTER_USE_KEY
        );
    }

    /** @return array<int,array{value:string,label:string,description:string}> */
    private static function levelOptions(): array
    {
        return array_values(array_map(static fn(array $level): array => [
            'value' => $level['key'],
            'label' => $level['label'],
            'description' => $level['description'],
        ], self::levels()));
    }

    /**
     * @param array<int|string,mixed> $raw
     * @return array<int,array{value:string,label:string,description:string}>
     */
    private static function options(array $raw): array
    {
        $options = [];
        foreach ($raw as $option) {
            if (is_array($option) && is_scalar($option['value'] ?? null)) {
                $options[] = [
                    'value' => (string)$option['value'],
                    'label' => (string)($option['label'] ?? $option['value']),
                    'description' => (string)($option['description'] ?? ''),
                ];
            }
        }
        return $options;
    }

    /** @param array<string,mixed> $spec */
    private static function isOption(array $spec, string $value): bool
    {
        return in_array($value, array_column((array)$spec['options'], 'value'), true);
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
            if ($spec['type'] === 'text' || $spec['type'] === 'choice') {
                $text = is_scalar($value) ? trim((string)$value) : '';
                // A choice that no longer exists is no decision at all, the
                // same as a key the catalogue has forgotten.
                if ($text !== '' && ($spec['type'] === 'text' || self::isOption($spec, $text))) {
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
            if ($spec['type'] === 'choice') {
                $choice = trim((string)$value);
                if (!self::isOption($spec, $choice)) {
                    throw HttpException::unprocessable(
                        '"' . $choice . '" is not one of the values of "' . $key . '". Use one of: '
                        . implode(', ', array_column($spec['options'], 'value')) . '.'
                    );
                }
                $current['params'][$key] = $choice;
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
        $resolved = self::withLevel(self::baseline(), self::levelOf(...$chain));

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

        return self::uncross($resolved, $chain);
    }

    /**
     * Keeps a level's page length from contradicting the one somebody chose.
     *
     * A course told by hand to write at least 3,000 words and put on a level
     * that asks for at most 2,000 would ask the model for a page that cannot
     * exist. The decision stands and the other bound moves out of its way. Of
     * two decisions the closer one stands: a chapter that is to have at most
     * 800 words a page means it, whatever its course asks for. Two made in the
     * same place are left alone: which of them was meant is not for this method
     * to say, and both screens warn about it.
     *
     * @param array{features:array<string,bool>,params:array<string,int|string>} $resolved
     * @param array<int|string,array<string,mixed>> $chain
     * @return array{features:array<string,bool>,params:array<string,int|string>}
     */
    private static function uncross(array $resolved, array $chain): array
    {
        $min = (int)($resolved['params']['min_length'] ?? 0);
        $max = (int)($resolved['params']['max_length'] ?? 0);
        if (!self::lengthsCross($min, $max)) {
            return $resolved;
        }
        // How close to the page it was decided: 0 by nobody, 1 for the installation.
        $decided = static function (string $key) use ($chain): int {
            $at = Config::isOverridden('details.params.' . $key . '.default') ? 1 : 0;
            foreach (array_values($chain) as $i => $level) {
                if (($level['params'][$key] ?? '') !== '') {
                    $at = $i + 2;
                }
            }
            return $at;
        };
        $closer = $decided('min_length') <=> $decided('max_length');
        if ($closer > 0) {
            $resolved['params']['max_length'] = $min * 2;
        } elseif ($closer < 0) {
            $resolved['params']['min_length'] = intdiv($max, 2);
        }
        return $resolved;
    }

    /**
     * The quality level that applies at the end of a chain.
     *
     * @param array{features:array<string,int>,params:array<string,int|string>} ...$chain
     */
    public static function levelOf(array ...$chain): string
    {
        foreach (array_reverse($chain) as $level) {
            $own = trim((string)($level['params'][self::LEVEL] ?? ''));
            if ($own !== '') {
                return $own;
            }
        }
        return (string)(self::catalogue()['params'][self::LEVEL]['default'] ?? self::LEVEL_CLASSIC);
    }

    /**
     * The shipped defaults with a level's answers over them.
     *
     * @param array{features:array<string,bool>,params:array<string,int|string>} $resolved
     * @return array{features:array<string,bool>,params:array<string,int|string>}
     */
    private static function withLevel(array $resolved, string $key): array
    {
        if (array_key_exists(self::LEVEL, $resolved['params'])) {
            $resolved['params'][self::LEVEL] = $key;
        }
        $level = self::levels()[$key] ?? null;
        foreach (['features', 'params'] as $group) {
            foreach ((array)($level[$group] ?? []) as $name => $value) {
                if (array_key_exists($name, $resolved[$group])) {
                    $resolved[$group][$name] = $value;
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
        // A row that is not decided here follows the quality level that is, so
        // what it would inherit is asked with that level in place - except by
        // the level's own row, which inherits the level above.
        $inherited = self::resolve(...$ancestors);
        $level = trim((string)($own['params'][self::LEVEL] ?? ''));
        if ($level !== '') {
            $above = $inherited['params'][self::LEVEL] ?? '';
            $inherited = self::resolve(...$ancestors, ...[['features' => [], 'params' => [self::LEVEL => $level]]]);
            $inherited['params'][self::LEVEL] = $above;
        }
        return [
            'own' => $own,
            'inherited' => $inherited,
            'effective' => self::resolve(...$ancestors, ...[$own]),
        ];
    }

    /** Test seam – forget the cached catalogue. */
    public static function flush(): void
    {
        self::$catalogue = null;
    }
}
