<?php
declare(strict_types=1);

namespace CourseForge\Domain;

use CourseForge\Support\Markdown;

/**
 * Turns the plain-text cross references the AI leaves behind into real links.
 *
 * While a page is written the model only writes a marker:
 *
 *     ... handled by the reactive system (🔗 Reactive state with ref) ...
 *
 * After the course has been published, every chapter and page has a BookStack
 * URL, and this class rewrites the markers – programmatically, with no second
 * AI call:
 *
 *     ... handled by the reactive system ([🔗 Reactive state with ref](https://…)) ...
 *
 * The stored page content always keeps the raw marker. Resolution happens on
 * the way out, which means it is idempotent, survives a re-generation and never
 * corrupts the source text if a target is renamed or removed.
 *
 * Three outcomes per marker:
 *   resolved  the target exists and is published  → real link
 *   pending   the target exists but is not pushed → marker kept, resolves later
 *   dropped   no such chapter or page, or it is this very page → plain text
 */
final class AutoLinker
{
    /**
     * The marker as the prompt contract defines it: ( 🔗 Title ).
     *
     * The title may hold balanced parentheses of its own, two levels deep. The
     * prompt asks for the title character for character, and "Arrays (Teil 1)"
     * is a perfectly ordinary one - but a title that could hold no parenthesis
     * at all meant its marker never matched, so it was neither resolved nor
     * reported and went out to the wiki as a raw "(🔗 Arrays (Teil 1))". A
     * title can still not hold a lone one, which keeps "(🔗 Foo) and (bar)" two
     * separate things.
     */
    private const MARKER = '\(\s*\x{1F517}\x{FE0F}?\s*(?<title>(?:[^()\r\n]|\((?:[^()\r\n]|\([^()\r\n]*\))*\)){1,200}?)\s*\)';

    /**
     * A code span or a marker, whichever begins first.
     *
     * A title may name code - "The `ref()` function" - and its marker then
     * holds a code span; a code span may quote a marker, and that one is no
     * marker. Splitting the text on code spans first, as this used to, cut the
     * first kind in two: it was neither resolved nor reported, and went out to
     * the wiki as it stood.
     */
    private const SPAN_OR_MARKER = '/`+[^`\n]*`+|' . self::MARKER . '/u';

    /** Markers that will actually be rewritten – anything inside code is ignored. */
    public static function countMarkers(string $markdown): int
    {
        if (!self::hasMarkers($markdown)) {
            return 0;
        }
        $count = 0;
        self::eachMarker($markdown, static function (string $marker) use (&$count): string {
            $count++;
            return $marker;
        });
        return $count;
    }

    /**
     * Hands every marker outside code to a callback, which answers with what
     * is to stand in its place.
     *
     * @param callable(string,string):string $replace the marker, its title
     */
    private static function eachMarker(string $markdown, callable $replace): string
    {
        $out = '';
        foreach (Markdown::segments($markdown, false) as $segment) {
            $out .= $segment['code'] ? $segment['text'] : (preg_replace_callback(
                self::SPAN_OR_MARKER,
                static fn(array $m): string => $m[0][0] === '`' ? $m[0] : $replace($m[0], trim($m['title'])),
                $segment['text']
            ) ?? $segment['text']);
        }
        return $out;
    }

    /** Cheap pre-check; may still be true when every marker sits inside code. */
    public static function hasMarkers(string $markdown): bool
    {
        return preg_match('/' . self::MARKER . '/u', $markdown) === 1;
    }

    /**
     * Rewrites every marker outside code blocks - the page as it goes to
     * BookStack.
     *
     * Every way out passes through here: the publisher, the fingerprint that
     * says whether a page is out of sync, and the MCP preview of a push. So
     * this is also where a table whose alignment row was drawn with dashes is
     * put right (Markdown::repairTables()), on the way out like the links and
     * for the same reason: the stored text stays what was written.
     *
     * @param bool $final whether this is the last pass there will be, as for an export: a target
     *        without an address becomes plain text, because no later push will turn it into a link
     * @return array{content:string,resolved:int,pending:int,dropped:int,unknown:string[]}
     */
    public static function apply(string $markdown, LinkIndex $index, int $selfPageId = 0, bool $final = false): array
    {
        $markdown = Markdown::repairTables($markdown);
        $result = ['content' => $markdown, 'resolved' => 0, 'pending' => 0, 'dropped' => 0, 'unknown' => []];
        if ($markdown === '' || !self::hasMarkers($markdown)) {
            return $result;
        }

        $resolved = 0;
        $pending = 0;
        $dropped = 0;
        $unknown = [];

        $result['content'] = self::eachMarker($markdown, static function (string $marker, string $wanted) use (
            $index, $selfPageId, $final, &$resolved, &$pending, &$dropped, &$unknown
        ): string {
            if ($wanted === '') {
                $dropped++;
                return '';
            }

            $target = $index->lookup($wanted, $selfPageId);

            if ($target === null) {
                $dropped++;
                $unknown[] = $wanted;
                return '(' . $wanted . ')';
            }
            if ($target['type'] === 'page' && $target['id'] === $selfPageId) {
                $dropped++; // a page linking to itself helps nobody
                return '(' . $target['title'] . ')';
            }
            if ($target['url'] === '') {
                $pending++; // not published yet – keep the marker for the next push
                return $final ? '(' . $target['title'] . ')' : $marker;
            }

            $resolved++;
            return '([🔗 ' . self::escapeLabel($target['title']) . '](' . $target['url'] . '))';
        });

        // Every marker sat inside code: hand back the byte-identical original so
        // the push hash cannot drift over pure line-ending normalisation.
        if ($resolved === 0 && $pending === 0 && $dropped === 0) {
            $result['content'] = $markdown;
            return $result;
        }

        $result['resolved'] = $resolved;
        $result['pending'] = $pending;
        $result['dropped'] = $dropped;
        $result['unknown'] = array_values(array_unique($unknown));
        return $result;
    }

    /** Convenience wrapper for the places that only need the text. */
    public static function render(string $markdown, LinkIndex $index, int $selfPageId = 0): string
    {
        return self::apply($markdown, $index, $selfPageId)['content'];
    }

    /** Square brackets inside a Markdown link label would end it early. */
    private static function escapeLabel(string $title): string
    {
        return str_replace(['[', ']'], ['\\[', '\\]'], $title);
    }
}
