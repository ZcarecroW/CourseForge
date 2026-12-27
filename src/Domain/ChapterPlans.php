<?php
declare(strict_types=1);

namespace CourseForge\Domain;

use CourseForge\Support\Db;
use CourseForge\Support\Text;

/**
 * The plan of a chapter: what its pages are written from.
 *
 * A page is written in a request of its own and sees the others only as far as
 * its prompt shows them. The course map tells it what each page owns, in one
 * line - enough to know that `watch` belongs to the next page, not enough to
 * know that the next page explains it with a shopping basket. So before the
 * pages of a chapter are written, the chapter is planned once: which sections
 * and which examples each page gets, what it introduces, what it takes as
 * known, and the facts all of them teach from.
 *
 * That one document does three jobs that used to be three problems:
 *
 *   - pages stop repeating each other, because what they say was divided
 *     before any of them said it - in a batch queue as well, where a page can
 *     never see its neighbours;
 *   - current knowledge arrives with enough detail to teach. "Version 3.6 adds
 *     a new mode" makes a model write about the new mode from memory; the
 *     signature and a working excerpt make it write about the real one;
 *   - it is paid for once per chapter and read from the cache by every page.
 *
 * Who made it is recorded and never acted on, the same as with the course
 * briefing (see Research): a client over MCP, CourseForge's own model and a
 * person at the keyboard all fill the same column.
 */
final class ChapterPlans
{
    /** About five thousand tokens, sent with every page of the chapter. */
    public const MAX_CHARS = 20000;

    /** @param array<string,mixed> $chapter */
    public static function of(array $chapter): string
    {
        return trim((string)($chapter['plan_md'] ?? ''));
    }

    /** @param array<string,mixed> $chapter */
    public static function has(array $chapter): bool
    {
        return self::of($chapter) !== '';
    }

    /**
     * What a plan was made for: the chapter's pages and what each one teaches.
     *
     * Titles and positions are left out on purpose. A page is found in the plan
     * by its title, and a corrected title or a moved chapter does not make the
     * plan wrong; a page added, removed or given something else to teach does.
     *
     * @param array<int,array<string,mixed>> $pages the chapter's rows, with id and scope
     */
    public static function key(array $pages): string
    {
        $parts = array_map(
            static fn(array $page): string => (int)$page['id'] . '|' . Text::tidy((string)($page['scope'] ?? '')),
            $pages
        );
        sort($parts);
        return $parts === [] ? '' : substr(hash('sha256', implode("\n", $parts)), 0, 24);
    }

    /**
     * Whether the chapter's pages have changed since it was planned.
     *
     * Such a plan is still used - it is right about every page it knows - and
     * is reported, so that somebody can decide to plan again.
     *
     * @param array<string,mixed> $chapter
     * @param array<int,array<string,mixed>> $pages
     */
    public static function isOutdated(array $chapter, array $pages): bool
    {
        return self::has($chapter)
            && (string)($chapter['plan_key'] ?? '') !== ''
            && (string)$chapter['plan_key'] !== self::key($pages);
    }

    /**
     * Pages the plan has no part for: no heading in it is their title. Such a
     * page is told that nothing was planned for it.
     *
     * @param array<int,array<string,mixed>> $pages
     * @return string[] their titles
     */
    public static function without(string $plan, array $pages): array
    {
        $lines = explode("\n", $plan);
        return array_values(array_filter(
            array_map(static fn(array $page): string => (string)$page['title'], $pages),
            static fn(string $title): bool => self::headed($lines, $title) === null
        ));
    }

    /**
     * Gives a page's part of its chapter's plan the title the page has now. A
     * page is found in the plan by its title, and one that was corrected - by a
     * person, or by the typesetter putting a curly apostrophe into it - was
     * told that it had no part, and to keep away from what is planned for the
     * others. So nobody wrote it.
     */
    public static function renamePage(int $chapterId, string $from, string $to): void
    {
        $chapter = $from === $to ? null : Db::row('SELECT plan_md FROM chapters WHERE id = ?', [$chapterId]);
        if ($chapter === null || self::of($chapter) === '') {
            return;
        }
        $lines = explode("\n", (string)$chapter['plan_md']);
        $old = self::headed($lines, $from);
        if ($old !== null && self::headed($lines, $to) === null) {
            $lines[$old[0]] = $old[1] . $to;
            Db::run('UPDATE chapters SET plan_md = ? WHERE id = ?', [implode("\n", $lines), $chapterId]);
        }
    }

    /**
     * The line of a plan that is headed with a title: a heading or a line in
     * bold, with or without a number or a word like "Page:" in front.
     *
     * @param string[] $lines
     * @return array{0:int,1:string}|null which line, and what stands in it before the title
     */
    private static function headed(array $lines, string $title): ?array
    {
        $bare = static fn(string $text): string => Text::titleKey(str_replace(['**', '__', '`'], '', $text));
        $wanted = $bare($title);
        foreach ($lines as $i => $line) {
            if (preg_match('/^(\s{0,3}#{1,6}\s+)(.+?)\s*#*\s*$/u', $line, $m) !== 1) {
                if (preg_match('/^\s{0,3}\*\*(.+)\*\*:?\s*$/u', $line, $m) !== 1) {
                    continue;
                }
                $m = ['', '## ', $m[1]];
            }
            // The title alone, behind "Page: ", behind "2.1 ", or behind both.
            foreach (['', '[^:]{1,40}:\s+', '\d+(?:\.\d+)*[.)]?\s+', '[^:]{1,40}:\s+\d+(?:\.\d+)*[.)]?\s+'] as $before) {
                if (preg_match('/^(' . $before . ')(.+)$/u', $m[2], $part) === 1 && $bare($part[2]) === $wanted) {
                    return [$i, $m[1] . $part[1]];
                }
            }
        }
        return null;
    }

    /**
     * Whether a chapter is to be planned, and whether the plan is researched.
     *
     * @param array<string,mixed> $project
     * @param array<string,mixed> $chapter
     * @return array{wanted:bool,research:bool,searches:int}
     */
    public static function settings(array $project, array $chapter): array
    {
        $details = Details::resolve(...Projects::chain($project, Chapters::settings($chapter)));
        $wanted = (bool)($details['features']['chapter_plans'] ?? false);
        return [
            'wanted' => $wanted,
            'research' => $wanted && (bool)($details['features']['chapter_research'] ?? false),
            'searches' => max(0, (int)($details['params']['chapter_research_searches'] ?? 0)),
        ];
    }

    /**
     * Stores a plan, or clears it with an empty text.
     *
     * @return array{stored:bool,characters:int,truncated:bool}
     */
    public static function store(int $projectId, int $chapterId, string $plan, string $source): array
    {
        Chapters::require($projectId, $chapterId);
        ['text' => $plan, 'truncated' => $truncated] = Text::cutAtLine($plan, self::MAX_CHARS);

        $pages = array_values(array_filter(
            Pages::outline($projectId),
            static fn(array $row): bool => (int)$row['chapter_id'] === $chapterId
        ));
        Chapters::update($chapterId, [
            'plan_md' => $plan,
            'plan_at' => $plan === '' ? 0 : time(),
            'plan_source' => $plan === '' ? '' : Research::source($source),
            'plan_key' => $plan === '' ? '' : self::key($pages),
        ]);
        Projects::touch($projectId);

        return ['stored' => $plan !== '', 'characters' => mb_strlen($plan), 'truncated' => $truncated];
    }

    /**
     * Where every chapter of a course stands.
     *
     * @param array<string,mixed> $project
     * @return array<int,array<string,mixed>> in course order
     */
    public static function overview(array $project): array
    {
        $byChapter = [];
        foreach (Pages::outline((int)$project['id']) as $row) {
            $byChapter[(int)$row['chapter_id']][] = $row;
        }
        $out = [];
        foreach (Chapters::ordered((int)$project['id']) as $chapter) {
            $pages = $byChapter[(int)$chapter['id']] ?? [];
            $out[] = [
                'chapter_id' => (int)$chapter['id'],
                'number' => (int)$chapter['idx'] + 1,
                'title' => (string)$chapter['title'],
                'pages' => count($pages),
                'written' => count(array_filter($pages, static fn(array $page): bool => $page['written'] === true)),
                'planned' => self::has($chapter),
                'outdated' => self::isOutdated($chapter, $pages),
                'planned_at' => (int)($chapter['plan_at'] ?? 0) ?: null,
                'source' => (string)($chapter['plan_source'] ?? ''),
                'characters' => mb_strlen(self::of($chapter)),
            ] + self::settings($project, $chapter);
        }
        return $out;
    }
}
