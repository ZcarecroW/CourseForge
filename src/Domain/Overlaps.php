<?php
declare(strict_types=1);

namespace CourseForge\Domain;

use CourseForge\Support\Text;

/**
 * Finds passages that two pages of a course both explain - without a model.
 *
 * Asking a model to read a whole course and point out what repeats costs as
 * much input as the course is long, and asking it chapter by chapter misses
 * the repetitions that matter most, because the pages of one chapter were
 * planned together and it is chapter two and chapter nine that both explain
 * the same thing. Counting words costs nothing and sees everything.
 *
 * Two pages that explain one concept share its vocabulary: the rare words of a
 * course, the ones that carry its subject, turn up together in both. So every
 * page is cut into passages of a paragraph or two, every word is weighted by
 * how few passages it appears in, and passages are compared by how much of
 * that weight they have in common (tf-idf and the cosine, the standard way of
 * asking whether two texts are about the same thing). A run of words that is
 * the same in both counts as a repetition whatever the rest looks like.
 *
 * It finds candidates, not mistakes. A page that builds on another uses its
 * words too, and telling a reminder from a repetition takes a reader - a
 * person, a connected client, or the review pass (see PageReviewer), which is
 * shown only what was found here.
 */
final class Overlaps
{
    /** From here on two passages are about the same thing. Set by trial: tests/overlaps.test.php. */
    private const SIMILAR = 0.36;

    /** How many of its rarest words a passage is looked up by. The rest only add to a score. */
    private const KEYWORDS = 24;

    /** The share of five-word runs that makes a passage a copy. */
    private const COPIED = 0.2;

    private const MIN_WORDS = 35;
    private const PASSAGE_WORDS = 130;

    /** Words are compared by their first letters, which is stemming enough for the languages courses are in. */
    private const STEM = 7;

    /**
     * Every pair of repeated passages in a course, the strongest first.
     *
     * `page` is the later of the two in reading order, the one that repeats;
     * `earlier` is the one the reader has met by then.
     *
     * @param int|null $pageId only the pairs in which this page is the later one
     * @return array<int,array<string,mixed>>
     */
    public static function find(int $projectId, ?int $pageId = null, int $limit = 100): array
    {
        $rows = array_values(array_filter(Pages::outline($projectId), static fn(array $row): bool => $row['written'] === true));
        if (count($rows) < 2) {
            return [];
        }
        $text = Pages::contents($projectId, array_map(static fn(array $row): int => (int)$row['id'], $rows));

        $passages = [];
        foreach ($rows as $order => $row) {
            foreach (self::passages($text[(int)$row['id']] ?? '') as $passage) {
                $passages[] = $passage + ['order' => $order];
            }
        }

        $only = null;
        if ($pageId !== null) {
            $only = array_search($pageId, array_map(static fn(array $row): int => (int)$row['id'], $rows), true);
            if ($only === false) {
                return [];
            }
        }

        // One line per pair of pages and heading: three passages of one
        // section that match three of another are one repetition.
        $found = [];
        foreach (self::compare($passages, $only === null ? null : (int)$only) as [$a, $b, $score, $copied, $words]) {
            [$first, $second] = $passages[$a]['order'] < $passages[$b]['order'] ? [$a, $b] : [$b, $a];
            $key = $passages[$first]['order'] . '|' . $passages[$first]['heading'] . '|'
                . $passages[$second]['order'] . '|' . $passages[$second]['heading'];
            if (isset($found[$key]) && $found[$key]['score'] >= $score) {
                continue;
            }
            $found[$key] = [
                'score' => round($score, 2),
                'copied' => $copied,
                'shared' => $words,
                'page' => self::side($rows, $passages[$second]),
                'earlier' => self::side($rows, $passages[$first]),
            ];
        }

        usort($found, static fn(array $x, array $y): int => $y['score'] <=> $x['score']);
        return array_slice($found, 0, $limit);
    }

    /**
     * Passages of a page: a paragraph or a few, under the heading they stand
     * below. Code, tables, diagrams and formulas are left out - two pages may
     * well show the same three lines of setup, and the words around them say
     * whether they explain the same thing.
     *
     * @return array<int,array{heading:string,text:string}>
     */
    public static function passages(string $markdown): array
    {
        $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
        $markdown = (string)preg_replace('/^[ \t]{0,3}(`{3,}|~{3,})[^\n]*\n.*?^[ \t]{0,3}\1[`~]*[ \t]*$/msu', '', $markdown);
        $markdown = (string)preg_replace('/\$\$.*?\$\$/su', '', $markdown);

        $out = [];
        $heading = '';
        $held = '';
        $flush = static function () use (&$out, &$heading, &$held): void {
            $words = self::countWords($held);
            $last = count($out) - 1;
            if ($words >= self::MIN_WORDS) {
                $out[] = ['heading' => $heading, 'text' => trim($held)];
            } elseif ($words > 0 && $last >= 0 && $out[$last]['heading'] === $heading) {
                $out[$last]['text'] .= "\n\n" . trim($held);
            }
            $held = '';
        };

        foreach (preg_split('/\n[ \t]*\n/u', $markdown) ?: [] as $block) {
            if (preg_match('/^[ \t]{0,3}#{1,6}[ \t]+([^\n]+)\n?(.*)$/su', $block, $m) === 1) {
                $flush();
                $heading = Text::tidy(str_replace(['**', '__', '`', '#'], '', $m[1]));
                $block = $m[2];
            }
            // A table is a grid of terms, not an explanation of them.
            if (trim($block) === '' || preg_match('/^\s*\|.*\|\s*$/mu', $block) === 1) {
                continue;
            }
            $held .= "\n\n" . $block;
            if (self::countWords($held) >= self::PASSAGE_WORDS) {
                $flush();
            }
        }
        $flush();
        return $out;
    }

    /**
     * @param array<int,array{heading:string,text:string,order:int}> $passages
     * @return iterable<int,array{0:int,1:int,2:float,3:bool,4:string[]}> index, index, score, copied, shared words
     */
    private static function compare(array $passages, ?int $only): iterable
    {
        $counts = [];
        $names = [];
        $code = [];
        $in = [];
        foreach ($passages as $i => $passage) {
            preg_match_all('/\p{L}[\p{L}\p{N}_]{2,}/u', $passage['heading'] . ' ' . self::plain($passage['text']), $m);
            $counts[$i] = [];
            foreach ($m[0] as $word) {
                // A name out of code - onWatcherCleanup, min_length - is not
                // inflected, and says more than any word of prose.
                $name = preg_match('/_|\p{Ll}\p{Lu}/u', $word) === 1;
                $stem = $name ? $word : mb_substr(mb_strtolower($word), 0, self::STEM);
                $code[$stem] = $name;
                $counts[$i][$stem] = ($counts[$i][$stem] ?? 0) + 1;
                $names[$stem] ??= $word;
            }
            foreach ($counts[$i] as $stem => $_) {
                $in[$stem] = ($in[$stem] ?? 0) + 1;
            }
        }

        // A word in every third passage says nothing about any of them.
        $total = count($passages);
        $weights = [];
        $lists = [];
        foreach ($counts as $i => $words) {
            // Empty for a passage of nothing but numbers, or of words that
            // are everywhere.
            $weights[$i] = [];
            $sum = 0.0;
            foreach ($words as $stem => $n) {
                if ($total > 12 && $in[$stem] > $total / 3) {
                    continue;
                }
                $weight = (1 + log($n)) * log(1 + $total / $in[$stem]) * ($code[$stem] ? 1.6 : 1.0);
                $weights[$i][$stem] = $weight;
                $sum += $weight * $weight;
            }
            $length = sqrt($sum);
            foreach ($weights[$i] as $stem => $weight) {
                $weights[$i][$stem] = $weight / $length;
            }
            arsort($weights[$i]);
            foreach (array_slice(array_keys($weights[$i]), 0, self::KEYWORDS) as $stem) {
                $lists[$stem][] = $i;
            }
        }

        $runs = [];
        foreach ($passages as $i => $passage) {
            if ($only !== null && $passage['order'] !== $only) {
                continue;
            }
            // Passages that share at least three of the words both are known
            // by. Only those are compared in full.
            $near = [];
            foreach (array_slice(array_keys($weights[$i]), 0, self::KEYWORDS) as $stem) {
                foreach ($lists[$stem] ?? [] as $j) {
                    $near[$j] = ($near[$j] ?? 0) + 1;
                }
            }
            foreach ($near as $j => $keywords) {
                // Each pair once, and never within a page. With one page asked
                // about, only against the pages before it.
                if ($keywords < 3
                    || ($only === null ? $passages[$j]['order'] <= $passage['order'] : $passages[$j]['order'] >= $only)) {
                    continue;
                }
                $score = 0.0;
                foreach ($weights[$i] as $stem => $weight) {
                    $score += $weight * ($weights[$j][$stem] ?? 0.0);
                }
                if ($score < self::SIMILAR / 2) {
                    continue;
                }
                $runs[$i] ??= self::runs($passage['text']);
                $runs[$j] ??= self::runs($passages[$j]['text']);
                $same = count(array_intersect_key($runs[$i], $runs[$j]));
                $copied = $same >= 8 && $same / max(1, min(count($runs[$i]), count($runs[$j]))) >= self::COPIED;
                if ($score < self::SIMILAR && !$copied) {
                    continue;
                }
                $shared = [];
                foreach ($weights[$i] as $stem => $weight) {
                    if (isset($weights[$j][$stem])) {
                        $shared[$stem] = $weight * $weights[$j][$stem];
                    }
                }
                arsort($shared);
                yield [$i, $j, $copied ? max($score, 0.9) : $score, $copied,
                    array_map(static fn(int|string $stem): string => $names[$stem], array_slice(array_keys($shared), 0, 6))];
            }
        }
    }

    /** @return array<string,true> every run of five words */
    private static function runs(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}_]+/u', mb_strtolower(self::plain($text)), $m);
        $out = [];
        for ($i = 0, $n = count($m[0]) - 4; $i < $n; $i++) {
            $out[implode(' ', array_slice($m[0], $i, 5))] = true;
        }
        return $out;
    }

    /** Without link targets, which are the same on every page that names a site. */
    private static function plain(string $text): string
    {
        return (string)preg_replace(['/\]\([^)\s]*\)/u', '#https?://\S+#u'], [']', ' '], $text);
    }

    private static function countWords(string $text): int
    {
        return (int)preg_match_all('/[\p{L}\p{N}]+/u', $text);
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @param array{heading:string,text:string,order:int} $passage
     * @return array<string,mixed>
     */
    private static function side(array $rows, array $passage): array
    {
        $row = $rows[$passage['order']];
        return [
            'page_id' => (int)$row['id'],
            'number' => ((int)$row['chapter_idx'] + 1) . '.' . ((int)$row['idx'] + 1),
            'title' => (string)$row['title'],
            'heading' => $passage['heading'],
            'excerpt' => Text::snippet($passage['text'], 320),
            'text' => $passage['text'],
        ];
    }
}
