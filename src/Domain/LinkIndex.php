<?php
declare(strict_types=1);

namespace CourseForge\Domain;

use CourseForge\Support\Db;
use CourseForge\Support\Text;

/**
 * Everything in one course that an auto link may point at.
 *
 * Built straight from the database, so a target only carries a URL once it has
 * actually been published to BookStack. Titles are matched leniently – exact
 * first, then a normalised key, then a unique prefix, then the closest match
 * above a similarity floor – because a model retyping a title is the common
 * case, not the exception.
 */
final class LinkIndex
{
    /** Below this, a "closest match" is a guess and gets rejected. */
    private const SIMILARITY_FLOOR = 0.86;

    /**
     * How much of a title a marker has to be before a prefix match is trusted.
     *
     * Four characters is short enough for a real abbreviation and long enough
     * that a stray initial, or a marker somebody left half-typed, does not
     * silently become a link to the first page that happens to start with it.
     */
    private const PREFIX_MIN_LENGTH = 4;

    /**
     * How close in length the two titles have to be.
     *
     * "Reactive state" against "Reactive state with ref" is 0.61 and should
     * match; "A" against "Advanced Vue" is 0.08 and should not. Half is a
     * comfortable line between an abbreviation and a coincidence.
     */
    private const PREFIX_MIN_COVERAGE = 0.5;

    /** @param array<int,array{type:string,id:int,title:string,url:string,key:string,chapter:int}> $entries */
    private function __construct(
        private readonly array $entries,
        /** @var array<string,int[]> normalised title → indexes into $entries, in course order */
        private readonly array $byKey,
    ) {
    }

    /**
     * A title as it is compared: Text::key(), with the two characters that
     * tell languages apart spelled out. Without that, C, C++ and C# are one
     * title, and a link to one of them led to whichever came last.
     */
    private static function keyOf(string $title): string
    {
        return Text::key((string)preg_replace(['/\+{2}/', '/(?<=\p{L})#/u'], [' plusplus ', ' sharp '], $title));
    }

    public static function forProject(int $projectId): self
    {
        return self::build($projectId, null);
    }

    /**
     * The same index, but with the URLs one particular wiki knows.
     *
     * A course published to two BookStack instances holds two books, and a link
     * written into the copy on one of them has to point inside that one. So the
     * URL a marker resolves to is a property of the target, not of the course,
     * and the publisher builds one index per target it is pushing to.
     */
    public static function forTarget(int $projectId, int $targetId): self
    {
        return self::build($projectId, $targetId);
    }

    private static function build(int $projectId, ?int $targetId): self
    {
        // Either the mirrored columns on the rows themselves, or the row one
        // target holds for each of them. The shape of the answer is identical;
        // only where the URL is read from differs.
        $select = static fn(string $table, string $column, string $order, string $chapter): string => $targetId === null
            ? "SELECT r.id, r.title, {$chapter} AS chapter, r.bs_url FROM {$table} r WHERE r.project_id = ? ORDER BY {$order}"
            : "SELECT r.id, r.title, {$chapter} AS chapter, COALESCE(i.bs_url, '') AS bs_url
                 FROM {$table} r
                 LEFT JOIN publish_items i ON i.{$column} = r.id AND i.target_id = ?
                WHERE r.project_id = ? ORDER BY {$order}";

        $args = static fn(): array => $targetId === null ? [$projectId] : [$targetId, $projectId];

        $entries = [];

        // Chapters first: when a chapter and a page normalise to the same key,
        // the page (added later) wins, which is what a reader expects.
        foreach ([['chapter', 'chapters', 'chapter_id', 'r.idx', 'r.id'], ['page', 'pages', 'page_id', 'r.chapter_id, r.idx', 'r.chapter_id']] as [$type, $table, $column, $order, $chapter]) {
            foreach (Db::rows($select($table, $column, $order, $chapter), $args()) as $row) {
                $entries[] = [
                    'type' => $type,
                    'id' => (int)$row['id'],
                    'title' => (string)$row['title'],
                    'url' => (string)$row['bs_url'],
                    'chapter' => (int)$row['chapter'],
                ];
            }
        }
        return self::fromEntries($entries);
    }

    /** @param array<int,array{type:string,id:int,title:string,url:string,chapter?:int}> $entries */
    public static function fromEntries(array $entries): self
    {
        $normalised = [];
        $byKey = [];
        foreach ($entries as $entry) {
            $entry['key'] = self::keyOf((string)$entry['title']);
            $entry['chapter'] ??= 0;
            $normalised[] = $entry;
            if ($entry['key'] !== '') {
                $byKey[$entry['key']][] = count($normalised) - 1;
            }
        }
        return new self($normalised, $byKey);
    }

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }

    /**
     * Finds the item a marker means.
     *
     * Every chapter of a course may end with a page called "Exercises". A
     * marker for it means the one of the chapter it is written in, so
     * `$fromPageId` says which page is asking; from anywhere else, and when
     * that chapter has none, it is the last one of the course.
     *
     * @return array{type:string,id:int,title:string,url:string}|null
     */
    public function lookup(string $title, int $fromPageId = 0): ?array
    {
        $key = self::keyOf($title);
        if ($key === '') {
            return null;
        }
        $same = $this->byKey[$key] ?? [];
        if (count($same) > 1 && $fromPageId > 0) {
            $chapter = $this->chapterOf($fromPageId);
            foreach ($same as $i) {
                $entry = $this->entries[$i];
                if ($entry['type'] === 'page' && $entry['chapter'] === $chapter && $entry['id'] !== $fromPageId) {
                    return $entry;
                }
            }
        }
        if ($same !== []) {
            return $this->entries[$same[count($same) - 1]];
        }

        // Looked for once. A course whose outline was designed again is full of
        // markers for titles that are gone, and each of them went through every
        // title there is, on every opening of the course.
        $guess = $this->guesses[$key] ??= $this->guess($key) ?? -1;
        return $guess === -1 ? null : $this->entries[$guess];
    }

    /**
     * The title a marker most likely means although it is not written like it.
     *
     * @return int|null its place among the entries
     */
    private function guess(string $key): ?int
    {
        // A unique prefix is unambiguous enough: "Reactive state" → "Reactive
        // state with ref". Only if it is actually a prefix of something,
        // though, and not merely its first letter.
        //
        // Without a floor this was the loosest rule in the file, and the
        // failure was silent in the worst way: in a course with one chapter
        // beginning "A", the marker "A" resolved to "Advanced Vue", was
        // published as a real link, and was counted as resolved rather than
        // dropped. Nobody reading the report would know a guess had been made.
        //
        // So the query must be long enough to be a title rather than an
        // initial, and the two keys must be close enough in length that one is
        // plausibly a shortening of the other. The similarity rule below is
        // floored at 0.86; this one had no floor at all.
        if (mb_strlen($key) >= self::PREFIX_MIN_LENGTH) {
            $prefixHits = [];
            foreach ($this->entries as $i => $entry) {
                if ($entry['key'] === '') {
                    continue;
                }
                if (!str_starts_with($entry['key'], $key) && !str_starts_with($key, $entry['key'])) {
                    continue;
                }
                $shorter = min(mb_strlen($key), mb_strlen($entry['key']));
                $longer = max(mb_strlen($key), mb_strlen($entry['key']));
                if ($longer > 0 && $shorter / $longer >= self::PREFIX_MIN_COVERAGE) {
                    $prefixHits[] = $i;
                }
            }
            if (count($prefixHits) === 1) {
                return $prefixHits[0];
            }
        }

        return $this->nearest($key, self::SIMILARITY_FLOOR, true);
    }

    /** The title somebody may have meant by a marker nothing answers to, for a person to judge. */
    public function closest(string $title, float $floor): ?string
    {
        $key = self::keyOf($title);
        $at = $key === '' ? null : $this->nearest($key, $floor, false);
        return $at === null ? null : $this->entries[$at]['title'];
    }

    /**
     * The entry whose title is most like a key, if one is more than $floor.
     *
     * @param bool $strict nearly the same words with another number in them are another page:
     *        "Arrays, part 1" is not a misspelling of "Arrays, part 2"
     */
    private function nearest(string $key, float $floor, bool $strict): ?int
    {
        $numbers = static fn(string $of): string => trim((string)preg_replace('/\D+/', ' ', $of));
        $wanted = $numbers($key);
        $length = strlen($key);
        $letters = count_chars($key, 1);

        $best = null;
        $bestScore = $floor;
        foreach ($this->entries as $i => $entry) {
            // No more alike than the letters they have in common allow. That is
            // counted in no time, and leaves next to nothing to compare in full.
            $theirs = $this->letters[$i] ??= count_chars($entry['key'], 1);
            $common = 0;
            foreach ($letters as $letter => $n) {
                $common += min($n, $theirs[$letter] ?? 0);
            }
            if (2 * $common <= $bestScore * ($length + strlen($entry['key'])) || ($strict && $numbers($entry['key']) !== $wanted)) {
                continue;
            }
            $score = Text::similarity($key, $entry['key']);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $i;
            }
        }
        return $best;
    }

    /** @var array<string,int> marker => the entry it was taken to mean, -1 for none */
    private array $guesses = [];

    /** @var array<int,array<int,int>> entry => how often each byte stands in its title */
    private array $letters = [];

    private function chapterOf(int $pageId): int
    {
        foreach ($this->entries as $entry) {
            if ($entry['type'] === 'page' && $entry['id'] === $pageId) {
                return $entry['chapter'];
            }
        }
        return 0;
    }
}
