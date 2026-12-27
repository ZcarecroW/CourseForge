<?php
declare(strict_types=1);

namespace CourseForge\Support;

/**
 * Minimal Markdown → HTML converter, and the Markdown a page goes out as.
 *
 * toHtml() is only used for book and chapter *descriptions*, which BookStack
 * stores as HTML. Page bodies are handed to BookStack as Markdown, touched only
 * where it would otherwise not be read as meant - see repairTables().
 */
final class Markdown
{
    public static function toHtml(string $markdown): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $markdown));
        if ($text === '') {
            return '';
        }

        $html = '';
        foreach (preg_split('/\n{2,}/', $text) ?: [] as $block) {
            $block = trim($block);
            if ($block !== '') {
                $html .= '<p>' . self::inline($block) . '</p>';
            }
        }
        return $html;
    }

    private static function inline(string $text): string
    {
        $text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $text = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $text) ?? $text;
        $text = preg_replace('/\*\*([^*]+)\*\*/u', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/u', '<em>$1</em>', $text) ?? $text;
        $text = preg_replace('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/u', '<a href="$2">$1</a>', $text) ?? $text;
        return nl2br($text, false);
    }

    /**
     * Splits Markdown into alternating prose and verbatim segments.
     *
     * Fenced code blocks and inline code spans must never be rewritten by the
     * auto-linker, so every transformation runs over the prose segments only.
     *
     * @param bool $spans whether inline code spans are split off as well. Without
     *        them only fenced blocks count as code.
     * @return array<int,array{code:bool,text:string}>
     */
    public static function segments(string $markdown, bool $spans = true): array
    {
        $segments = [];
        $buffer = '';
        $fence = null;

        // Split *after* each newline so the original line endings – and the
        // presence or absence of a trailing one – survive reassembly byte for byte.
        // A fence is closed by a run of the same character at least as long as
        // the one that opened it, which is how CommonMark lets a four-backtick
        // block quote a three-backtick example inside it. Matching on the
        // character alone closed the outer block at the inner example, and the
        // rest of the block was then prose - which the typography pass and the
        // auto-linker are free to rewrite.
        foreach (preg_split('/(?<=\n)/', $markdown, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            if (preg_match('/^\s{0,3}(`{3,}|~{3,})/', $line, $m) === 1) {
                if ($fence === null) {
                    if ($buffer !== '') {
                        $segments[] = ['code' => false, 'text' => $buffer];
                    }
                    $fence = $m[1];
                    $buffer = $line;
                    continue;
                }
                if ($m[1][0] === $fence[0] && strlen($m[1]) >= strlen($fence)) {
                    $segments[] = ['code' => true, 'text' => $buffer . $line];
                    $buffer = '';
                    $fence = null;
                    continue;
                }
            }
            $buffer .= $line;
        }
        if ($buffer !== '') {
            $segments[] = ['code' => $fence !== null, 'text' => $buffer];
        }

        if (!$spans) {
            return $segments;
        }

        // Split the prose segments once more on inline code spans.
        $out = [];
        foreach ($segments as $segment) {
            if ($segment['code']) {
                $out[] = $segment;
                continue;
            }
            $parts = preg_split('/(`+[^`\n]*`+)/u', $segment['text'], -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
            foreach ($parts as $i => $part) {
                if ($part !== '') {
                    $out[] = ['code' => $i % 2 === 1, 'text' => $part];
                }
            }
        }
        return $out;
    }

    /**
     * Applies $transform to every prose segment and reassembles the document.
     * With an identity transform the result is byte-identical to the input.
     */
    public static function mapProse(string $markdown, callable $transform): string
    {
        $out = '';
        foreach (self::segments($markdown) as $segment) {
            $out .= $segment['code'] ? $segment['text'] : $transform($segment['text']);
        }
        return $out;
    }

    /**
     * Every character that is drawn as a dash: the hyphen-minus Markdown asks
     * for, and the hyphens, dashes and minus sign a model, a word processor or
     * an autocorrect put in its place. As the inside of a character class.
     */
    public const DASHES = '\-\x{2010}-\x{2015}\x{2212}';

    /**
     * Puts back the alignment row of a table that was written with dashes.
     *
     * GitHub-flavoured Markdown - the preview's and BookStack's - recognises a
     * table by the row under its header, and that row has to be made of
     * hyphen-minus: `| --- | :---: |`. One drawn with en or em dashes, as in
     * `| – | – | – |`, is just text, and the whole table is then printed as
     * lines of pipes. A model, a pasted text or a typographer's pass can
     * produce that row, because to the eye it is the same one.
     *
     * Only a row that cannot be anything else is touched: every cell of it is
     * dashes with an optional colon at either end, at least one of them is not
     * a hyphen-minus, it stands directly under a row with a pipe in it, and
     * the two have the same number of cells, as a table's header and
     * alignment row must. Each run of dashes becomes `---`; colons, spacing,
     * pipes and line endings stay as they were, so line numbers do too.
     * Nothing inside a fenced block is looked at, and a document without a
     * single such dash comes back untouched.
     *
     * This runs on the way out - for BookStack in AutoLinker::apply(), for the
     * preview in assets/js/core/tables.js, which follows the same fixtures
     * (tools/table-fixtures.json) - and never on what is stored.
     */
    public static function repairTables(string $markdown): string
    {
        if (preg_match('/[\x{2010}-\x{2015}\x{2212}]/u', $markdown) !== 1) {
            return $markdown;
        }

        $dash = '[' . self::DASHES . ']+';
        $cell = '[ \t]*:?' . $dash . ':?[ \t]*';
        $alignment = '/^ {0,3}\|?' . $cell . '(?:\|' . $cell . ')*\|?[ \t]*$/u';

        $lines = preg_split('/(?<=\n)/', $markdown, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $fence = null;
        $above = '';
        foreach ($lines as $i => $line) {
            $body = rtrim($line, "\r\n");
            // The fences as segments() reads them: closed by the same
            // character, at least as many of it.
            if (preg_match('/^[ \t]{0,3}(`{3,}|~{3,})/', $body, $m) === 1) {
                if ($fence === null) {
                    $fence = $m[1];
                } elseif ($m[1][0] === $fence[0] && strlen($m[1]) >= strlen($fence)) {
                    $fence = null;
                }
                $above = '';
                continue;
            }
            if ($fence !== null) {
                continue;
            }
            if (str_contains($body, '|')
                && preg_match('/[\x{2010}-\x{2015}\x{2212}]/u', $body) === 1
                && preg_match($alignment, $body) === 1
                && str_contains($above, '|')
                && self::cellCount($above) === self::cellCount($body)) {
                $lines[$i] = (string)preg_replace('/' . $dash . '/u', '---', $body) . substr($line, strlen($body));
            }
            $above = $body;
        }

        return implode('', $lines);
    }

    /** How many cells a table row has: pipes between them, an outer pair optional, an escaped one text. */
    private static function cellCount(string $row): int
    {
        $row = trim($row, " \t");
        if (str_starts_with($row, '|')) {
            $row = substr($row, 1);
        }
        if (str_ends_with($row, '|') && !str_ends_with($row, '\\|')) {
            $row = substr($row, 0, -1);
        }
        return count(preg_split('/(?<!\\\\)\|/', $row) ?: []);
    }

    /**
     * An answer handed over inside a code fence, without the fence.
     *
     * A page can also begin with a code block and end with another one, and
     * then the first and the last line are not a pair. The fences in between
     * tell: inside a wrapper the first one opens a block and names its
     * language, between two blocks it is the bare end of the first.
     */
    private static function unwrap(string $markdown): string
    {
        if (preg_match('/^\s*```(markdown|md)?[ \t]*\n(.*)\n```\s*$/s', $markdown, $m) !== 1) {
            return $markdown;
        }
        $fences = preg_match_all('/^[ \t]{0,3}`{3,}[ \t]*(\S*)/m', $m[2], $inside) ?: 0;
        return $fences % 2 === 0 && ($m[1] !== '' || $fences === 0 || $inside[1][0] !== '') ? $m[2] : $markdown;
    }

    /**
     * Removes a redundant leading heading from a generated page.
     * A level-1 heading always goes (BookStack owns the page title); a level-2
     * heading only when it merely repeats that title.
     */
    public static function stripLeadingHeading(string $markdown, string $pageTitle = ''): string
    {
        $markdown = trim(str_replace(["\r\n", "\r"], "\n", $markdown));
        $markdown = self::unwrap($markdown);
        $markdown = ltrim($markdown, "\n ");

        $markdown = preg_replace('/^#\s+[^\n]*\n+/u', '', $markdown, 1) ?? $markdown;       // ATX  H1
        $markdown = preg_replace('/^[^\n]+\n={3,}\s*\n+/u', '', $markdown, 1) ?? $markdown; // Setext H1

        if ($pageTitle !== '' && preg_match('/^##\s+([^\n]*)\n+/u', $markdown, $m) === 1) {
            $heading = Text::key($m[1]);
            if ($heading !== '' && $heading === Text::key($pageTitle)) {
                $markdown = substr($markdown, strlen($m[0]));
            }
        }
        return trim($markdown);
    }
}
