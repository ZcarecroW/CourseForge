<?php
declare(strict_types=1);

namespace CourseForge\Support;

/** Small, dependency-free string helpers shared across the domain. */
final class Text
{
    /** Collapses runs of whitespace and trims – used for titles and tag names. */
    public static function tidy(string $value): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * A file-system path, spelled the way the machine spells it, for a person
     * to read.
     *
     * CF_ROOT comes from dirname(__DIR__), so on Windows it arrives in Windows
     * spelling - "G:\Coding\CourseForge" - while everything built on top of it
     * appends "/data" or "/tools/cron.php" the way the whole codebase writes
     * paths. What comes out is the mongrel "G:\Coding\CourseForge/data/config.json":
     * perfectly good for fopen(), and wrong on a screen. This puts one separator
     * through the whole string, so an administrator can read the path, recognise
     * it, and paste it into a file manager.
     *
     * FOR DISPLAY ONLY. Nothing that is opened, compared or written may be built
     * from the result. The updater decides which of its own files it is allowed
     * to replace by comparing realpath() output, and realpath() answers in the
     * platform's spelling of the moment; a path that had been through here would
     * compare unequal and the guard would fall the wrong way - which, in a
     * routine that deletes and overwrites program files, is not a cosmetic
     * mistake. Put a path through this on its way into an API response or a
     * printed line, and never on its way into a file operation.
     */
    public static function path(string $path): string
    {
        if ($path === '') {
            return '';
        }

        $sep = DIRECTORY_SEPARATOR;

        // Only ever rewritten on a platform whose separator is the backslash.
        // On Unix a backslash is an ordinary, legal character in a file name,
        // so touching one there would rename the file this is describing.
        if ($sep === '\\') {
            $path = str_replace('/', $sep, $path);
        }

        // A leading "\\" is a UNC host and has to survive the collapse below.
        $prefix = '';
        if ($sep === '\\' && str_starts_with($path, '\\\\')) {
            $prefix = '\\\\';
            $path = substr($path, 2);
        }

        while (str_contains($path, $sep . $sep)) {
            $path = str_replace($sep . $sep, $sep, $path);
        }

        return $prefix . $path;
    }

    /**
     * Comparison key for title matching: lower case, punctuation removed,
     * whitespace collapsed. "Reactive State (ref & reactive)" and
     * "reactive state ref reactive" therefore compare equal.
     */
    public static function key(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = (string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value);
        return trim((string)preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * Two titles are the same title when these are equal.
     *
     * Capitals do not count, and neither do the things a typesetter, an editor
     * or a Mac changes without anybody meaning anything by it: curly quotes for
     * straight ones, a dash of another length, a space that does not break, an
     * é made of two characters. Pages are found again by their titles, and an
     * outline that came back with other apostrophes replaced every page that
     * has one. assets/js/core/outline.js has the same rule.
     */
    public static function titleKey(string $title): string
    {
        if (class_exists(\Normalizer::class)) {
            $title = \Normalizer::normalize($title, \Normalizer::FORM_C) ?: $title;
        }
        $title = preg_replace(
            ['/[\x{2018}\x{2019}\x{201B}\x{02BC}\x{00B4}`]/u', '/[\x{201C}\x{201D}\x{201E}\x{201F}\x{00AB}\x{00BB}]/u',
                '/[\x{2010}-\x{2015}\x{2212}]/u', '/\x{2026}/u', '/[\x{200B}\x{00AD}\x{FEFF}]/u', '/\s+/u'],
            ["'", '"', '-', '...', '', ' '],
            $title
        ) ?? $title;
        return mb_strtolower(trim($title));
    }

    /** 0.0 – 1.0 similarity, used as the last resort when matching link targets. */
    public static function similarity(string $a, string $b): float
    {
        if ($a === '' || $b === '') {
            return 0.0;
        }
        if ($a === $b) {
            return 1.0;
        }
        // similar_text is O(n^2); the inputs here are titles, so that is fine.
        similar_text($a, $b, $percent);
        return $percent / 100;
    }

    /** "1 page", "2 pages" - a number and what it counts, the way people write it. */
    public static function count(int $number, string $one, ?string $many = null): string
    {
        return number_format($number) . ' ' . ($number === 1 ? $one : $many ?? $one . 's');
    }

    /**
     * Word count that behaves on non-ASCII text (str_word_count does not).
     *
     * Chinese and Japanese write no spaces between words, so a run of their
     * characters is not one word however long it is: a twenty-five character
     * sentence used to count as one. Each such character counts on its own,
     * which is how every word processor counts them, and a Latin run stops
     * where such a character begins. Korean keeps its spaces and needs no
     * special case.
     */
    public static function words(string $value): int
    {
        $cjk = '\p{Han}\p{Hiragana}\p{Katakana}';
        // Marks as well as letters: the vowels of Hindi, Bengali or Tamil are
        // signs on the letter before them, and so are those of Arabic and
        // Hebrew where they are written. Without them every one ended a word.
        // And only letters and numerals of the first three: newer versions of
        // PCRE count what is used with a script to it, down to its full stop.
        $pattern = '/(?=[\p{L}\p{N}])[' . $cjk . ']|(?:(?![' . $cjk . '])[\p{L}\p{N}])(?:(?![' . $cjk . '])[\p{L}\p{M}\p{N}\'’\-])*/u';

        return preg_match_all($pattern, $value) ?: 0;
    }

    /**
     * A Markdown text held to a length, cut at the end of a line.
     *
     * A text that stops in the middle of a URL is worse than one that stops a
     * paragraph early. A fence the cut left open is closed again, so that what
     * follows the text in a prompt is not read as code.
     *
     * @return array{text:string,truncated:bool}
     */
    public static function cutAtLine(string $text, int $max): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if (mb_strlen($text) <= $max) {
            return ['text' => $text, 'truncated' => false];
        }
        $cut = mb_substr($text, 0, $max);
        $break = mb_strrpos($cut, "\n");
        $cut = rtrim($break !== false && $break > $max / 2 ? mb_substr($cut, 0, $break) : $cut);
        if ((int)preg_match_all('/^```/m', $cut) % 2 === 1) {
            $cut .= "\n```";
        }
        return ['text' => $cut, 'truncated' => true];
    }

    /**
     * An id out of a decoded request, or null for anything that is not one.
     *
     * Compared before it is cast: 1e300 is a perfectly good JSON number, and
     * casting it is a warning from PHP 8.5 on, which the front controller
     * turns into a 500.
     */
    public static function id(mixed $value): ?int
    {
        if (is_string($value) && preg_match('/^\s*\d{1,18}\s*$/', $value) === 1) {
            $value = (int)$value;
        }
        if (is_float($value) && $value >= 1 && $value < 1e15 && floor($value) === $value) {
            $value = (int)$value;
        }
        return is_int($value) && $value > 0 ? $value : null;
    }

    /** A whole number within bounds out of a decoded request - compared before it is cast, see id(). */
    public static function whole(mixed $value, int $min, int $max, int $default): int
    {
        if (!is_numeric($value)) {
            return max($min, min($max, $default));
        }
        $number = (float)$value;
        return match (true) {
            is_nan($number) => max($min, min($max, $default)),
            $number <= $min => $min,
            $number >= $max => $max,
            default => (int)$number,
        };
    }

    /** One-line excerpt for error messages. */
    public static function snippet(string $value, int $length = 300): string
    {
        $value = trim((string)preg_replace('/\s+/u', ' ', $value));
        return $value === '' ? '(empty body)' : mb_substr($value, 0, $length);
    }

    /** Stable fingerprint over an ordered list of parts. */
    public static function hash(string ...$parts): string
    {
        return sha1(implode("\x1f", $parts));
    }

    /**
     * Splits "Tag1, Tag2; Tag3" into a clean, case-insensitively unique list.
     * Used for tag markers, tag pools and any other comma separated field.
     *
     * @return string[]
     */
    public static function splitList(string $list): array
    {
        $out = [];
        // The commas and semicolons of Chinese, Japanese and Arabic as well.
        foreach (preg_split('/[,;\n{}\x{FF0C}\x{3001}\x{FF1B}\x{060C}]+/u', $list) ?: [] as $part) {
            $name = self::tagName((string)$part);
            if ($name !== '') {
                $out = self::mergeUnique($out, [$name]);
            }
        }
        return $out;
    }

    /**
     * A name without what was put around it: quotes, emphasis, a pair of
     * brackets. A pair, and only around the whole of it - "JavaScript (ES6)"
     * has brackets of its own.
     */
    private static function tagName(string $part): string
    {
        $name = trim(self::tidy($part), " \t\"'`*_");
        $name = preg_replace(['/^\[(.*)\]$/u', '/^\((.*)\)$/u'], '$1', $name) ?? $name;
        // The hash only in front, where it is a hashtag. Behind a letter it is
        // part of a name: C#, F#.
        return trim(ltrim($name, "# \t\"'`*_"));
    }

    /**
     * Union of two name lists, first spelling wins, comparison is case-insensitive.
     *
     * @param string[] $a
     * @param string[] $b
     * @return string[]
     */
    public static function mergeUnique(array $a, array $b): array
    {
        $seen = [];
        foreach ([...$a, ...$b] as $name) {
            $seen[mb_strtolower((string)$name)] ??= (string)$name;
        }
        return array_values($seen);
    }
}
