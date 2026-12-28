<?php
declare(strict_types=1);

namespace CourseForge\Export;

use CourseForge\Support\Markdown;

/**
 * One page's Markdown, the way it has to be to stand in a file with others.
 *
 * A page is written for BookStack: its title is not in the text, its sections
 * start at level two, formulas stand in \( … \), and nothing else shares the
 * page with it. In a file for Typora or Obsidian all four are different. These
 * are the changes that takes, each a pass of its own over the text and none of
 * them aware of a course.
 */
final class PageText
{
    /** Markdown has no seventh level. What would be one becomes a line in bold. */
    private const DEEPEST = 6;

    /**
     * Moves the headings of a page below its title.
     *
     * The title stands at $level, so a "## " section - the highest a page has -
     * goes one below it, and everything else keeps its distance. A "# " in the
     * text, which only somebody writing by hand puts there, counts as a section
     * too: nothing in a page stands beside its title. Headings underlined with
     * === or --- come out as "#" ones, which are the only kind with six levels.
     *
     * A code block the page left open is closed. In BookStack it swallows the
     * rest of the page; here it would swallow the rest of the course.
     *
     * @return array{text:string,headings:string[],bold:int} the headings as readers show them, in
     *         order, and how many were too deep to stay one
     */
    public static function below(string $markdown, int $level): array
    {
        $out = [];
        $headings = [];
        $fence = null;      // what the open code block began with, and what stands before it on its lines
        $paragraph = null;  // where in $out the paragraph being read began, and how deep in quotations
        $gap = false;       // a line in bold is a paragraph, and needs an empty line behind it
        $bold = 0;

        $heading = static function (string $before, int $was, string $title) use (&$out, &$headings, &$gap, &$bold, $level): void {
            $now = $level + max(1, $was - 1);
            if ($now <= self::DEEPEST) {
                $out[] = $before . str_repeat('#', $now) . ($title === '' ? '' : ' ' . $title);
                $headings[] = self::plain($title);
                return;
            }
            if ($title === '') {
                return;
            }
            if ($out !== [] && trim((string)end($out), " \t>") !== '') {
                $out[] = rtrim($before);
            }
            $out[] = $before . '**' . trim(str_replace(['**', '__'], '', $title)) . '**';
            $gap = true;
            $bold++;
        };

        foreach (explode("\n", $markdown) as $line) {
            preg_match('/^((?:[ \t]{0,3}>[ \t]?)*)(.*)$/s', $line, $m);
            [, $before, $body] = $m;

            if (preg_match('/^((?:[ \t]*(?:[-*+]|\d{1,9}[.)])[ \t]+)*[ \t]*)(`{3,}|~{3,})(.*)$/', $body, $f) === 1) {
                if ($fence === null && ($f[2][0] === '~' || !str_contains($f[3], '`'))) {
                    $fence = ['mark' => $f[2], 'before' => $before . preg_replace('/\S/', ' ', $f[1])];
                    $paragraph = null;
                    if ($gap) {
                        $out[] = '';
                        $gap = false;
                    }
                    $out[] = $line;
                    continue;
                }
                if ($fence !== null && $f[2][0] === $fence['mark'][0]
                    && strlen($f[2]) >= strlen($fence['mark']) && trim($f[3]) === '') {
                    $fence = null;
                    $out[] = $line;
                    continue;
                }
            }
            if ($fence !== null) {
                $out[] = $line;
                continue;
            }

            if (trim($body) === '') {
                $paragraph = null;
                $gap = false;
                $out[] = $line;
                continue;
            }
            if (preg_match('/^ {0,3}(#{1,6})(?:[ \t]+(.*))?$/', $body, $h) === 1) {
                $paragraph = null;
                $heading($before, strlen($h[1]), trim((string)preg_replace('/(?:^|[ \t]+)#+[ \t]*$/', '', $h[2] ?? '')));
                continue;
            }
            // Underlined: what stands over the line is the title, all of it.
            $depth = substr_count($before, '>');
            if ($paragraph !== null && $paragraph[1] === $depth && preg_match('/^ {0,3}(=+|-+)[ \t]*$/', $body, $h) === 1) {
                $title = array_map(static fn(string $l): string => trim($l, " \t>"), array_splice($out, $paragraph[0]));
                $paragraph = null;
                $heading($before, $h[1][0] === '=' ? 1 : 2, trim(implode(' ', $title)));
                continue;
            }

            if ($gap) {
                $out[] = rtrim($before);
                $gap = false;
            }
            // Not a paragraph: a list, a table, a line of HTML, an indented block.
            $isText = preg_match('/^(?: {4}|\t| {0,3}(?:[-*+]|\d{1,9}[.)])(?:[ \t]|$)| {0,3}[|<])/', $body) !== 1;
            $paragraph = $isText || $paragraph !== null ? $paragraph ?? [count($out), $depth] : null;
            $out[] = $line;
        }

        if ($fence !== null) {
            $out[] = $fence['before'] . $fence['mark'];
        }
        return ['text' => implode("\n", $out), 'headings' => $headings, 'bold' => $bold];
    }

    /**
     * Formulas between dollar signs, the way every Markdown program reads them,
     * and with that the dollars of a price told apart from them.
     *
     * CourseForge writes \( … \) because BookStack takes it, and because "$5 to
     * $9" then needs no care. Typora, Obsidian, VS Code and GitHub take $ … $,
     * where the same sentence turns into a formula - so there every other
     * dollar gets a backslash. Code, addresses and what already has one stay.
     */
    public static function formulas(string $markdown): string
    {
        // A block on a single line becomes three, which are one in every program.
        $markdown = implode('', array_map(static fn(array $segment): string => $segment['code'] ? $segment['text'] : (string)preg_replace(
            '/^([ \t>]*)\$\$[ \t]*(\S[^\n]*?)[ \t]*\$\$[ \t]*$/m',
            "\$1\$\$\n\$1\$2\n\$1\$\$",
            $segment['text']
        ), Markdown::segments($markdown, false)));

        return Markdown::mapProse($markdown, static fn(string $prose): string => (string)preg_replace_callback(
            '/\$\$(?:(?!\n[ \t]*\n).)+?\$\$'                    // a block, which stays
            . '|\\\\\(((?:(?!\n[ \t]*\n).)+?)\\\\\)'            // \( … \)
            . '|<[^<>\s][^<>\n]*>|\]\([^()\s]*\)|https?:\/\/\S+' // tags and addresses
            . '|\\\\.'                                          // whatever is escaped already
            . '|\$/su',
            static fn(array $m): string => match (true) {
                isset($m[1]) => '$' . trim((string)preg_replace('/\s*\n[ \t>]*/', ' ', $m[1])) . '$',
                $m[0] === '$' => '\\$',
                default => $m[0],
            },
            $prose
        ));
    }

    /**
     * Gives the footnotes and link references of a page names nobody else uses.
     *
     * "[1]: https://…" holds for a whole document. Two pages that each have a
     * [1] are fine as two pages; in one file, both links lead to the first.
     */
    public static function ownLabels(string $markdown, string $mark): string
    {
        $labels = [];
        $name = static fn(string $label): string => $label[0] === '^' ? '^' . $mark . '-' . substr($label, 1) : $label . '-' . $mark;
        // The definitions first, each with a sign that it is done: behind a
        // reference in a sentence there can be a colon as well.
        $markdown = implode('', array_map(static function (array $segment) use (&$labels, $name): string {
            return $segment['code'] ? $segment['text'] : (string)preg_replace_callback(
                '/^([ \t>]{0,6})\[(?:(\^[^\]\s]+)\]:|([^\[\]\n]+)\]:(?=[ \t]*(?:<[^>\n]*>|\S+)(?:[ \t]+(?:"[^"\n]*"|\'[^\'\n]*\'|\([^)\n]*\)))?[ \t]*$))/mu',
                static function (array $m) use (&$labels, $name): string {
                    $label = $m[2] !== '' ? $m[2] : $m[3];
                    $labels[mb_strtolower($label)] = true;
                    return $m[1] . "[\x01" . $name($label) . ']:';
                },
                $segment['text']
            );
        }, Markdown::segments($markdown, false)));
        if ($labels === []) {
            return $markdown;
        }

        $known = static fn(string $label): bool => isset($labels[mb_strtolower($label)]);
        $markdown = Markdown::mapProse($markdown, static fn(string $prose): string => (string)preg_replace_callback(
            '/\\\\.|\[([^\[\]\n\x01]+)\](\[([^\[\]\n]*)\]|\()?/su',
            static function (array $m) use ($known, $name): string {
                $first = $m[1] ?? '';
                $behind = $m[2] ?? '';
                if ($first === '' || $behind === '(') {
                    return $m[0];
                }
                if ($behind !== '') {
                    $label = $m[3] !== '' ? $m[3] : $first;                  // [text][label] and [label][]
                    return $known($label) ? '[' . $first . '][' . $name($label) . ']' : $m[0];
                }
                if (!$known($first)) {
                    return $m[0];
                }
                return $first[0] === '^' ? '[' . $name($first) . ']' : '[' . $first . '][' . $name($first) . ']';
            },
            $prose
        ));
        return str_replace("\x01", '', $markdown);
    }

    /**
     * Cuts a page at its sections, then at its paragraphs, into pieces no
     * larger than wanted - as few cuts of the finer kind as that takes. Never
     * inside a code block, a table, a formula or a list, so a piece can still
     * be too large when one of those is.
     *
     * @param callable(string):int $size how much a block counts for
     * @return string[]
     */
    public static function pieces(string $markdown, int $max, callable $size): array
    {
        $blocks = array_map(static fn(array $block): array => $block + ['size' => $size($block['text']) + 2], self::blocks($markdown));
        $cut = static function (array $blocks, int $depth) use (&$cut, $max): array {
            $whole = static fn(): array => [implode("\n\n", array_column($blocks, 'text'))];
            if (count($blocks) < 2 || array_sum(array_column($blocks, 'size')) <= $max) {
                return $whole();
            }
            $groups = [];
            foreach ($blocks as $i => $block) {
                $begins = $depth > self::DEEPEST
                    ? $i > 0 && $blocks[$i - 1]['level'] === 0               // a heading stays with what follows it
                    : $block['level'] > 0 && $block['level'] <= $depth;
                if ($groups === [] || $begins) {
                    $groups[] = [];
                }
                $groups[count($groups) - 1][] = $block;
            }
            if (count($groups) === 1) {
                return $depth > self::DEEPEST ? $whole() : $cut($blocks, $depth + 1);
            }
            return array_merge(...array_map(static fn(array $group): array => $cut($group, $depth > self::DEEPEST ? $depth : $depth + 1), $groups));
        };
        return $cut($blocks, 2);
    }

    /**
     * The blocks of a page: what stands between two empty lines and can be read
     * without its neighbours.
     *
     * @return array<int,array{text:string,level:int}> level 0 for anything that is no heading
     */
    private static function blocks(string $markdown): array
    {
        $blocks = [];
        $lines = [];
        $fence = null;
        $formula = false;
        $close = static function () use (&$blocks, &$lines): void {
            $text = trim(implode("\n", $lines), "\n");
            $lines = [];
            if ($text !== '') {
                $blocks[] = ['text' => $text, 'level' => preg_match('/^ {0,3}(#{1,6})(?:[ \t]|$)/', $text, $m) === 1 ? strlen($m[1]) : 0];
            }
        };

        $all = explode("\n", $markdown);
        foreach ($all as $i => $line) {
            if (preg_match('/^[ \t>]*(?:(?:[-*+]|\d{1,9}[.)])[ \t]+)*(`{3,}|~{3,})(.*)$/', $line, $f) === 1) {
                if ($fence === null && ($f[1][0] === '~' || !str_contains($f[2], '`'))) {
                    $fence = $f[1];
                } elseif ($fence !== null && $f[1][0] === $fence[0] && strlen($f[1]) >= strlen($fence) && trim($f[2]) === '') {
                    $fence = null;
                }
            } elseif ($fence === null && preg_match('/^[ \t>]*\$\$[ \t]*$/', $line) === 1) {
                $formula = !$formula;
            }
            $open = $fence !== null || $formula;

            if (!$open && trim($line) === '') {
                // The next line that says something decides: indented, or one
                // more item, it still belongs to the list above.
                $next = '';
                for ($j = $i + 1; $j < count($all) && $next === ''; $j++) {
                    $next = rtrim($all[$j]);
                }
                $inList = $lines !== [] && preg_match('/^ {0,3}(?:[-*+]|\d{1,9}[.)])[ \t]/', $lines[0]) === 1;
                if ($inList && preg_match('/^(?:[ \t]{2,}\S| {0,3}(?:[-*+]|\d{1,9}[.)])[ \t])/', $next) === 1) {
                    $lines[] = $line;
                    continue;
                }
                $close();
                continue;
            }
            // A heading ends what stands above it, empty line or not.
            if (!$open && $lines !== [] && preg_match('/^ {0,3}#{1,6}(?:[ \t]|$)/', $line) === 1) {
                $close();
            }
            $lines[] = $line;
            if (!$open && count($lines) === 1 && preg_match('/^ {0,3}#{1,6}(?:[ \t]|$)/', $line) === 1) {
                $close();
            }
        }
        $close();
        return $blocks;
    }

    /**
     * A title as Markdown: what would be read as formatting, a tag or a formula
     * gets a backslash, and `code` stays code.
     *
     * @param bool $inLink whether it stands between the square brackets of a link, which its own would end
     */
    public static function title(string $title, bool $inLink = false): string
    {
        $parts = preg_split('/(`+[^`]*`+)/u', $title, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$title];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $parts[$i] = (string)preg_replace(
                    [
                        '/\\\\(?=[!-\/:-@\[-`{-~])/',                       // a backslash that would escape
                        '/[*$]|~(?=~)|(?<=~)~/',
                        '/(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])/u',          // snake_case is no emphasis
                        '/<(?=[a-z\/!?])/i',
                        '/&(?=#?\w+;)/',
                        $inLink ? '/[\[\]]/' : '/\](?=[(\[])/',             // or a link somebody did not mean
                    ],
                    ['\\\\\\\\', '\\\\$0', '\\\\_', '\\<', '&amp;', '\\\\$0'],
                    $part
                );
            }
        }
        // "C #" - hashes at the end of a heading are closed, not shown.
        return (string)preg_replace('/(?<=\s)(#+)$/', '\\\\$1', implode('', $parts));
    }

    /**
     * What a heading reads like once its formatting is gone. Readers make the
     * anchor from this.
     */
    public static function plain(string $heading): string
    {
        $text = (string)preg_replace(['/!?\[([^\]]*)\](?:\([^)]*\)|\[[^\]]*\])/u', '/\\\\([!-\/:-@\[-`{-~])/', '/<[^>]+>/'], ['$1', '$1', ''], $heading);
        return trim(str_replace(['**', '__', '`', '*'], '', $text));
    }

    /**
     * The anchor of a heading: GitHub's rule, which VS Code and most others
     * follow. Letters of every language stay, punctuation goes, and each space
     * becomes a hyphen.
     */
    public static function anchor(string $plain): string
    {
        return str_replace(' ', '-', (string)preg_replace('/[^\p{L}\p{M}\p{N}\p{Pc}\- ]+/u', '', mb_strtolower($plain)));
    }
}
