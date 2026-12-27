<?php
declare(strict_types=1);

namespace CourseForge\Ai;

use CourseForge\Domain\ChapterPlans;
use CourseForge\Domain\Chapters;
use CourseForge\Domain\Details;
use CourseForge\Domain\Overlaps;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Research;
use CourseForge\Support\HttpException;
use CourseForge\Support\Runtime;
use CourseForge\Support\Text;
use Throwable;

/**
 * Checks a finished page and corrects what is wrong with it.
 *
 * Two questions, each switched on by itself and asked in one request:
 *
 *   - does the page contradict the facts it was written from? A model that has
 *     the current signature in front of it still writes the old one now and
 *     then, because it has seen the old one ten thousand times;
 *   - does it explain again what an earlier page explains? CourseForge finds
 *     the passages itself (see Overlaps), so a page with none is not asked
 *     about and costs nothing.
 *
 * The answer is a handful of replacements, never the page. Handing back three
 * thousand words to change twenty would cost as much as writing the page did,
 * and would invite the model to improve what nobody complained about. Each
 * replacement has to quote the page exactly and exactly once; one that does
 * not is dropped, so the worst a confused answer can do is nothing.
 */
final class PageReviewer
{
    /** Pairs shown to the model. Beyond that a page wants rewriting, not correcting. */
    private const MAX_PAIRS = 6;

    /** A page that a check has cut to less than this much of itself was not corrected but damaged. */
    private const LEAST_LEFT = 0.5;

    /**
     * What the course asks to have checked on this page.
     *
     * @param array<string,mixed> $project
     * @param array<string,mixed> $page a row of the pages table
     * @return array{facts:bool,overlaps:bool}
     */
    public static function wanted(array $project, array $page): array
    {
        $chapter = Chapters::require((int)$project['id'], (int)$page['chapter_id']);
        $features = Details::resolve(...Projects::chain(
            $project,
            Chapters::settings($chapter),
            Pages::settings($page),
        ))['features'];
        return [
            'facts' => ($features['fact_check'] ?? false) && self::hasFacts($project, $chapter),
            'overlaps' => (bool)($features['fix_overlaps'] ?? false),
        ];
    }

    /**
     * Whether there is anything to compare a page with. Without a briefing or
     * a plan it would be the model's own memory, which is what wrote the page.
     *
     * @param array<string,mixed> $project
     * @param array<string,mixed> $chapter
     */
    private static function hasFacts(array $project, array $chapter): bool
    {
        return Research::has($project) || ChapterPlans::has($chapter);
    }

    /**
     * The check after a page was written, if the course asks for one. Never
     * throws: the page is there, and a check that failed can be repeated.
     *
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $project
     */
    public static function runQuietly(array $profile, array $project, int $pageId): void
    {
        try {
            $wanted = self::wanted($project, Pages::require((int)$project['id'], $pageId));
            if ($wanted['facts'] || $wanted['overlaps']) {
                self::run($profile, $project, $pageId, $wanted['facts'], $wanted['overlaps']);
            }
        } catch (Throwable $e) {
            Runtime::log('page.review', $e);
        }
    }

    /**
     * Asking for the facts on a course that has none is not a mistake to be
     * told about: whoever presses the button wants whatever can be checked.
     *
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $project
     * @return array{asked:bool,changes:array<int,array{before:string,after:string,why:string}>,dropped:int}
     */
    public static function run(array $profile, array $project, int $pageId, bool $facts, bool $overlaps): array
    {
        $projectId = (int)$project['id'];
        $page = Pages::require($projectId, $pageId);
        $content = (string)$page['content'];
        if (trim($content) === '') {
            throw HttpException::unprocessable('This page has no text yet, so there is nothing to check.');
        }
        $facts = $facts && self::hasFacts($project, Chapters::require($projectId, (int)$page['chapter_id']));

        $pairs = $overlaps ? Overlaps::find($projectId, $pageId, self::MAX_PAIRS) : [];
        if (!$facts && $pairs === []) {
            self::record($pageId, $facts, $overlaps, [], 0);
            return ['asked' => false, 'changes' => [], 'dropped' => 0];
        }

        $plan = PageGenerator::plan($profile, $project, $pageId);
        $library = Prompt::library($profile);
        $vars = [
            'language' => Completion::language($profile),
            'page_title' => (string)$page['title'],
            'existing_content' => $content,
            'overlaps' => self::describe($pairs),
        ];

        $answer = Completion::run(
            $profile,
            'page',
            Prompt::join(
                Prompt::slot($library, 'review_system', $vars),
                $facts ? Prompt::slot($library, 'review_facts', $vars) : '',
                $pairs !== [] ? Prompt::slot($library, 'review_overlaps', $vars) : '',
            ),
            Prompt::slotOrDefault($library, 'review_user', $vars, "The page \"{{page_title}}\":\n\n{{existing_content}}"),
            context: $plan['context'],
            effort: $plan['effort'],
            for: PageGenerator::usedFor($project, $page, 'review'),
        );

        $applied = self::apply($content, self::parse($answer));

        // Read again: a person may have edited the page while the check ran,
        // and a correction of the text as it was must not undo that.
        if ($applied['changes'] !== [] && (string)Pages::require($projectId, $pageId)['content'] === $content) {
            Pages::update($pageId, ['content' => PageGenerator::setPunctuation($project, $applied['content'])]);
            Projects::touch($projectId);
        } else {
            $applied['changes'] = [];
        }
        self::record($pageId, $facts, $overlaps, $applied['changes'], $applied['dropped']);

        return ['asked' => true, 'changes' => $applied['changes'], 'dropped' => $applied['dropped']];
    }

    /**
     * The replacement blocks out of an answer.
     *
     * @return array<int,array{find:string,replace:string,why:string}>
     */
    public static function parse(string $answer): array
    {
        $answer = str_replace(["\r\n", "\r"], "\n", $answer);
        preg_match_all(
            '/^<{5,9} ?FIND[ \t]*\n(.*?)\n={5,9}[ \t]*\n(.*?)\n?>{5,9} ?REPLACE[ \t]*(?:\n+WHY:[ \t]*([^\n]*))?/msu',
            $answer,
            $blocks,
            PREG_SET_ORDER
        );
        return array_map(static fn(array $m): array => [
            'find' => $m[1],
            'replace' => $m[2],
            'why' => trim($m[3] ?? ''),
        ], $blocks);
    }

    /**
     * Applies replacements to a page, dropping every one that does not name
     * its passage beyond doubt.
     *
     * @param array<int,array{find:string,replace:string,why:string}> $edits
     * @return array{content:string,changes:array<int,array{before:string,after:string,why:string}>,dropped:int}
     */
    public static function apply(string $content, array $edits): array
    {
        $original = $content;
        $changes = [];
        $dropped = 0;
        foreach ($edits as $edit) {
            $find = trim($edit['find'], "\n");
            $replace = trim($edit['replace'], "\n");
            if (trim($find) === '' || $find === $replace || substr_count($content, $find) !== 1
                || self::fences($find) !== self::fences($replace)) {
                $dropped++;
                continue;
            }
            $at = (int)strpos($content, $find);
            $content = substr($content, 0, $at) . $replace . substr($content, $at + strlen($find));
            $changes[] = ['before' => $find, 'after' => $replace, 'why' => $edit['why']];
        }

        if ($changes !== [] && mb_strlen($content) < mb_strlen($original) * self::LEAST_LEFT) {
            return ['content' => $original, 'changes' => [], 'dropped' => $dropped + count($changes)];
        }
        // A passage taken out whole leaves its blank lines behind.
        $content = trim((string)preg_replace('/\n{4,}/', "\n\n\n", $content));
        return ['content' => $content, 'changes' => $changes, 'dropped' => $dropped];
    }

    /** Whether a passage opens a code block it does not close, or the reverse. */
    private static function fences(string $text): int
    {
        return (int)preg_match_all('/^[ \t]*(?:`{3,}|~{3,})/m', $text) % 2;
    }

    /** @param array<int,array<string,mixed>> $pairs */
    private static function describe(array $pairs): string
    {
        $out = [];
        foreach ($pairs as $i => $pair) {
            $out[] = 'Pair ' . ($i + 1) . "\n\n"
                . 'On this page' . ($pair['page']['heading'] !== '' ? ', under "' . $pair['page']['heading'] . '"' : '') . ":\n"
                . $pair['page']['text'] . "\n\n"
                . 'On the earlier page "' . $pair['earlier']['title'] . '"'
                . ($pair['earlier']['heading'] !== '' ? ', under "' . $pair['earlier']['heading'] . '"' : '') . ":\n"
                . $pair['earlier']['text'];
        }
        return implode("\n\n---\n\n", $out);
    }

    /**
     * Keeps what was checked and changed with the page, so that a corrected
     * page says it was corrected.
     *
     * @param array<int,array{before:string,after:string,why:string}> $changes
     */
    private static function record(int $pageId, bool $facts, bool $overlaps, array $changes, int $dropped): void
    {
        Pages::update($pageId, ['review' => json_encode([
            'at' => time(),
            'facts' => $facts,
            'overlaps' => $overlaps,
            'dropped' => $dropped,
            'changes' => array_map(static fn(array $change): array => [
                'before' => mb_substr($change['before'], 0, 1500),
                'after' => mb_substr($change['after'], 0, 1500),
                'why' => Text::snippet($change['why'] !== '' ? $change['why'] : 'No reason given.', 300),
            ], $changes),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '']);
    }
}
