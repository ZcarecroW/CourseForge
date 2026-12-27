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
 * Languages that put no spaces between their words are compared by pairs of
 * characters instead, which is how search engines index them.
 *
 * The text is read a few pages at a time and let go. What is kept of a passage
 * is its words as numbers, packed into strings: held as arrays, a course of
 * four hundred long pages took more memory than a server gives a request, and
 * the check that runs after every page ended the worker.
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

    /** What its keywords alone have to come to before a pair is compared in full. */
    private const PROMISING = 0.07;

    /** The share of five-word runs that makes a passage a copy. */
    private const COPIED = 0.2;

    private const MIN_WORDS = 35;
    private const PASSAGE_WORDS = 130;

    /** Words are compared by their first letters, which is stemming enough for the languages courses are in. */
    private const STEM = 7;

    /** How many pages are read from the database at a time, and kept for looking a passage up again. */
    private const PAGES_AT_ONCE = 20;

    /** Scripts whose words are not set apart by spaces, or carry their grammar at the end: compared by pairs of characters. */
    private const PAIRED = '\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}';

    /** The same for scripts of letters and vowel signs, where four of them say about as much. */
    private const QUARTETS = '\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}';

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
        $only = null;
        if ($pageId !== null) {
            $only = array_search($pageId, array_map(static fn(array $row): int => (int)$row['id'], $rows), true);
            if ($only === false) {
                return [];
            }
            // What comes after this page has nothing to do with the question,
            // except for how common its words are.
        }

        // One line per pair of pages and heading: three passages of one
        // section that match three of another are one repetition.
        $found = [];
        self::$pages = []; // from an earlier search, and the pages may have changed since
        foreach (self::compare($projectId, $rows, $only) as [$first, $second, $score, $copied, $words]) {
            $key = $first['order'] . '|' . $first['heading'] . '|' . $second['order'] . '|' . $second['heading'];
            if (isset($found[$key]) && $found[$key]['score'] >= $score) {
                continue;
            }
            $found[$key] = [
                'score' => round($score, 2),
                'copied' => $copied,
                'shared' => $words,
                'page' => self::side($rows, $second),
                'earlier' => self::side($rows, $first),
            ];
        }

        self::$pages = [];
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
     * The passages of some pages, a few pages at a time.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return iterable<int,array{order:int,heading:string,text:string}>
     */
    private static function read(int $projectId, array $rows, int $from = 0, ?int $to = null): iterable
    {
        foreach (array_chunk(array_slice($rows, $from, $to === null ? null : $to - $from, true), self::PAGES_AT_ONCE, true) as $some) {
            $text = Pages::contents($projectId, array_map(static fn(array $row): int => (int)$row['id'], $some));
            foreach ($some as $order => $row) {
                foreach (self::passages($text[(int)$row['id']] ?? '') as $passage) {
                    yield $passage + ['order' => (int)$order];
                }
            }
        }
    }

    /**
     * The pairs that say the same, the earlier passage first.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return iterable<int,array{0:array<string,mixed>,1:array<string,mixed>,2:float,3:bool,4:string[]}>
     */
    private static function compare(int $projectId, array $rows, ?int $only): iterable
    {
        $numbers = []; // word => its number
        $in = [];      // number => in how many passages it stands
        $code = [];    // number => whether it is a name out of code
        $places = [];  // passage => [page in reading order, which passage of it]
        $words = [];   // passage => the numbers of its words, packed
        $times = [];   // passage => how often each of them, packed
        foreach (self::read($projectId, $rows) as $passage) {
            ['counts' => $counts, 'code' => $names] = self::terms($passage);
            $own = [];
            foreach ($counts as $term => $_) {
                $number = $numbers[$term] ??= count($numbers);
                $in[$number] = ($in[$number] ?? 0) + 1;
                $code[$number] = isset($names[$term]);
                $own[] = $number;
            }
            $last = $places === [] ? null : $places[count($places) - 1];
            $places[] = [$passage['order'], $last !== null && $last[0] === $passage['order'] ? $last[1] + 1 : 0];
            $words[] = pack('V*', ...$own);
            $times[] = pack('C*', ...array_map(static fn(int $n): int => min(255, $n), array_values($counts)));
        }
        unset($numbers);

        // How much each word of a passage says about it, the strongest first:
        // nothing if it stands in every third passage.
        $total = count($places);
        $weigh = static function (int $i) use (&$words, &$times, $in, $code, $total): array {
            $often = unpack('C*', $times[$i]) ?: [];
            $weights = [];
            $sum = 0.0;
            foreach (unpack('V*', $words[$i]) ?: [] as $n => $number) {
                if ($total > 12 && $in[$number] > $total / 3) {
                    continue;
                }
                $weight = (1 + log($often[$n])) * log(1 + $total / $in[$number]) * ($code[$number] ? 1.6 : 1.0);
                $weights[$number] = $weight;
                $sum += $weight * $weight;
            }
            $length = sqrt($sum);
            foreach ($weights as $number => $weight) {
                $weights[$number] = $weight / $length;
            }
            arsort($weights);
            return $weights;
        };

        // Which passages are known by a word. Asked about one page, its own
        // are entered first and those before it held against them; otherwise
        // every passage is held against the ones before it, and then entered.
        // Either way each pair comes up once, and never within a page.
        $known = [];
        $kept = [];
        $enter = static function (int $i, array $weights) use (&$known, &$kept): void {
            $kept[$i] = [pack('V*', ...array_keys($weights)), pack('g*', ...array_values($weights))];
            foreach (array_slice($weights, 0, self::KEYWORDS, true) as $number => $weight) {
                $known[$number][0][] = $i;
                $known[$number][1][] = $weight;
            }
        };
        if ($only !== null) {
            foreach ($places as $i => [$order]) {
                if ($order === $only) {
                    $enter($i, $weigh($i));
                }
            }
        }
        foreach ($places as $i => [$order]) {
            if ($only !== null && $order >= $only) {
                break;
            }
            $weights = $weigh($i);
            $near = [];
            $shares = [];
            foreach (array_slice($weights, 0, self::KEYWORDS, true) as $number => $weight) {
                foreach ($known[$number][0] ?? [] as $n => $j) {
                    $shares[$j] = ($shares[$j] ?? 0) + 1;
                    $near[$j] = ($near[$j] ?? 0.0) + $weight * $known[$number][1][$n];
                }
            }
            foreach ($near as $j => $score) {
                if ($shares[$j] < 3 || $score < self::PROMISING || $places[$j][0] === $order) {
                    continue;
                }
                $theirs = unpack('g*', $kept[$j][1]) ?: [];
                $shared = [];
                foreach (unpack('V*', $kept[$j][0]) ?: [] as $n => $number) {
                    if (isset($weights[$number])) {
                        $shared[$number] = $weights[$number] * $theirs[$n];
                    }
                }
                if (array_sum($shared) < self::SIMILAR / 2) {
                    continue;
                }
                [$first, $second] = $only !== null ? [$i, $j] : [$j, $i];
                $earlier = self::passageAt($projectId, $rows, ...$places[$first]);
                $later = self::passageAt($projectId, $rows, ...$places[$second]);
                $match = self::judge($earlier, $later, $shared, unpack('V*', $words[$second]) ?: []);
                if ($match !== null) {
                    yield [$earlier, $later, ...$match];
                }
            }
            if ($only === null) {
                $enter($i, $weights);
            }
        }
    }

    /** @var array<int,array<int,array{heading:string,text:string}>> the pages looked up last, by id */
    private static array $pages = [];

    /**
     * One passage again, by its place on its page.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array{heading:string,text:string,order:int}
     */
    private static function passageAt(int $projectId, array $rows, int $order, int $at): array
    {
        $id = (int)$rows[$order]['id'];
        if (!isset(self::$pages[$id])) {
            if (count(self::$pages) >= self::PAGES_AT_ONCE) {
                unset(self::$pages[array_key_first(self::$pages)]); // not array_shift(), which gives them new numbers
            }
            self::$pages[$id] = self::passages(Pages::contents($projectId, [$id])[$id] ?? '');
        }
        return (self::$pages[$id][$at] ?? ['heading' => '', 'text' => '']) + ['order' => $order];
    }

    /**
     * Whether two passages explain the same thing: how alike they are, whether
     * one is a copy, and the words that say so.
     *
     * @param array{heading:string,text:string} $earlier
     * @param array{heading:string,text:string} $later
     * @param array<int,float> $shared what each word they share adds, by its number
     * @param array<int,int> $numbers the words of $later, in the order terms() has them
     * @return array{0:float,1:bool,2:string[]}|null
     */
    private static function judge(array $earlier, array $later, array $shared, array $numbers): ?array
    {
        $score = array_sum($shared);
        $a = self::runs($earlier['text']);
        $b = self::runs($later['text']);
        $same = count(array_intersect_key($a, $b));
        $copied = $same >= 8 && $same / max(1, min(count($a), count($b))) >= self::COPIED;
        if ($score < self::SIMILAR && !$copied) {
            return null;
        }
        arsort($shared);
        $named = array_combine($numbers, self::terms($later, true)['names']);
        return [
            $copied ? max($score, 0.9) : $score,
            $copied,
            array_map(static fn(int $number): string => $named[$number] ?? '', array_slice(array_keys($shared), 0, 6)),
        ];
    }

    /**
     * The words of a passage as they are compared: how often each stands in it,
     * which of them are names out of code, and how each was written.
     *
     * @param array{heading:string,text:string} $passage
     * @return array{counts:array<int|string,int>,code:array<int|string,true>,names:array<int,string>}
     */
    private static function terms(array $passage, bool $asWritten = false): array
    {
        $text = $passage['heading'] . ' ' . self::plain($passage['text']);

        // A name out of code - onWatcherCleanup, min_length - is not inflected,
        // and says more than any word of prose. All of them at once, because
        // looking at every word took longer than everything else together.
        preg_match_all('/(?<![\p{L}\p{N}_])\p{L}[\p{L}\p{N}]*(?:_|\p{Ll}\p{Lu})[\p{L}\p{N}_]*/u', $text, $m);
        $code = array_fill_keys($m[0], true);

        $counts = [];
        $names = [];
        $part = '[\p{L}\p{M}\p{N}_]';
        $dense = self::PAIRED . self::QUARTETS;
        preg_match_all('/((?![' . $dense . '])\p{L}(?:(?![' . $dense . '])' . $part . '){2,' . (self::STEM - 1) . '})(?:(?![' . $dense . '])' . $part . ')*/u', $text, $m);
        foreach ($m[0] as $i => $word) {
            $term = isset($code[$word]) ? $word : mb_strtolower($m[1][$i]);
            $counts[$term] = ($counts[$term] ?? 0) + 1;
            $names[$term] ??= $word;
        }
        foreach ([2 => self::PAIRED, 4 => self::QUARTETS] as $long => $scripts) {
            if (preg_match_all('/[' . $scripts . '][' . $scripts . '\p{M}]*/u', $text, $m) === 0) {
                continue;
            }
            foreach ($m[0] as $run) {
                $letters = mb_str_split($run);
                for ($at = 0, $end = count($letters) - $long; $at <= $end; $at++) {
                    $term = implode('', array_slice($letters, $at, $long));
                    if ($long === 2 && preg_match('/^\p{Hiragana}+$/u', $term) === 1) {
                        continue; // the grammar of a Japanese sentence, not its subject
                    }
                    $counts[$term] = ($counts[$term] ?? 0) + 1;
                    $names[$term] ??= $term;
                }
            }
        }
        return ['counts' => $counts, 'code' => $code, 'names' => $asWritten ? array_values($names) : []];
    }

    /**
     * Every run of five words, or of twelve characters where there are no
     * spaces to tell words by.
     *
     * @return array<int,true>
     */
    private static function runs(string $text): array
    {
        $text = mb_strtolower(self::plain($text));
        $dense = '[' . self::PAIRED . self::QUARTETS . ']';
        preg_match_all('/' . $dense . '|(?:(?!' . $dense . ')[\p{L}\p{M}\p{N}_])+/u', $text, $m);
        $long = count(preg_grep('/^' . $dense . '/u', $m[0]) ?: []) * 2 > count($m[0]) ? 12 : 5;
        $out = [];
        for ($i = 0, $n = count($m[0]) - $long + 1; $i < $n; $i++) {
            $out[crc32(implode(' ', array_slice($m[0], $i, $long)))] = true;
        }
        return $out;
    }

    /** Without link targets, which are the same on every page that names a site. */
    private static function plain(string $text): string
    {
        return (string)preg_replace(['/\]\([^)\s]*\)/u', '#https?://\S+#u'], [']', ' '], $text);
    }

    /** Words; in a text without spaces three characters count as two, which is about what they are. */
    private static function countWords(string $text): int
    {
        $dense = '[' . self::PAIRED . self::QUARTETS . ']';
        $characters = (int)preg_match_all('/' . $dense . '/u', $text);
        return (int)preg_match_all('/(?:(?!' . $dense . ')[\p{L}\p{M}\p{N}])+/u', $text) + (int)round($characters * 0.6);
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
