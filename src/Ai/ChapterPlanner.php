<?php
declare(strict_types=1);

namespace CourseForge\Ai;

use CourseForge\Domain\ChapterPlans;
use CourseForge\Domain\Chapters;
use CourseForge\Domain\Details;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Research;
use CourseForge\Support\Config;
use CourseForge\Support\HttpException;
use CourseForge\Support\Lock;
use CourseForge\Support\Runtime;

/**
 * Plans a chapter before its pages are written. What a plan is and why there
 * is one is in ChapterPlans; this is the request that makes it.
 *
 * The same prompt is handed to a connected client by `get_chapter_brief`, so a
 * plan made in somebody's own subscription and one made on an AI account are
 * asked for in the same words.
 *
 * It runs on the profile's outline model: dividing a chapter is the same kind
 * of work as designing the course, it happens once per chapter rather than
 * once per page, and every page inherits whatever it gets wrong.
 */
final class ChapterPlanner
{
    /** How long a chapter being planned is held between two renewals; see Runtime::keepAlive(). */
    private const LEASE_SECONDS = 180;

    /**
     * The prompt for one chapter plan, without sending anything.
     *
     * `context` opens with the very segment the chapter's pages open with, so
     * a provider that caches prompts reads it from the cache here as well.
     *
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $project
     * @param array<string,mixed> $chapter
     * @param bool $canSearch whether whoever makes the plan has a web search. Told to
     *        research without one, a model writes down what it remembers and
     *        invents where it read it.
     * @return array{context:string[],system:string,user:string,research:bool,max_searches:int}
     */
    public static function prompt(
        array $profile,
        array $project,
        array $chapter,
        string $feedback = '',
        bool $canSearch = true,
    ): array {
        $library = Prompt::library($profile);
        $rows = Pages::outline((int)$project['id']);
        $chapters = Chapters::ordered((int)$project['id']);
        $pages = array_values(array_filter(
            $rows,
            static fn(array $row): bool => (int)$row['chapter_id'] === (int)$chapter['id']
        ));
        if ($pages === []) {
            throw HttpException::unprocessable('This chapter has no pages yet, so there is nothing to plan.');
        }

        $settings = ChapterPlans::settings($project, $chapter);
        $settings['research'] = $settings['research'] && $canSearch;
        $details = Details::resolve(...Projects::chain($project, Chapters::settings($chapter)));
        $vars = $details['params'] + [
            'language' => Completion::language($profile),
            'app_name' => Config::str('app.name', 'CourseForge'),
            'topic' => (string)$project['topic'],
            'book_title' => Projects::bookTitle($project),
            'book_description' => (string)$project['book_desc'],
            'course_structure' => CourseContext::map($rows, $chapters),
            'course_structure_full' => (string)$project['structure_md'],
            'research_findings' => Research::of($project),
            'research_block' => Research::block($project),
            'chapter_index' => (int)$chapter['idx'] + 1,
            'chapter_title' => (string)$chapter['title'],
            'chapter_description' => (string)$chapter['description'],
            'page_list' => implode("\n", array_map(
                static fn(array $row): string => '- ' . CourseContext::line($row),
                $pages
            )),
            'plan_max_chars' => number_format(ChapterPlans::MAX_CHARS),
            'feedback' => trim($feedback),
        ];

        $length = array_filter([
            (int)$vars['min_length'] > 0 ? 'at least ' . (int)$vars['min_length'] : '',
            (int)$vars['max_length'] > 0 ? 'at most ' . (int)$vars['max_length'] : '',
        ]);
        $existing = ChapterPlans::of($chapter);

        return [
            'context' => [PageGenerator::courseSegment($library, $vars, $project)],
            'system' => Prompt::join(
                Prompt::slot($library, 'global_system', $vars),
                (string)($vars['audience'] ?? '') !== '' ? Prompt::slot($library, 'audience_block', $vars) : '',
                Prompt::slot($library, 'chapter_plan_system', $vars),
                Prompt::slot($library, $settings['research'] ? 'chapter_plan_research' : 'chapter_plan_memory', $vars),
            ),
            'user' => Prompt::join(
                Prompt::slotOrDefault($library, 'chapter_plan_user', $vars,
                    "Plan chapter {{chapter_index}}: {{chapter_title}}\n\n{{chapter_description}}\n\n{{page_list}}"),
                // A plan that knows how long a page is gives it as many
                // sections as fit, rather than as many as come to mind.
                $length !== [] ? 'Each page will have ' . implode(' and ', $length) . ' words. Plan sections for that length.' : '',
                self::elements($details['features']),
                $existing !== '' && trim($feedback) !== ''
                    ? "The plan as it stands:\n\n" . $existing . "\n\nRewrite it, applying this:\n" . trim($feedback)
                    : '',
            ),
            'research' => $settings['research'],
            'max_searches' => $settings['searches'],
        ];
    }

    /**
     * Makes the plan with CourseForge's own model and stores it.
     *
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $project
     * @return array<string,mixed> the chapter, with its plan
     */
    public static function run(array $profile, array $project, int $chapterId, string $feedback = ''): array
    {
        $projectId = (int)$project['id'];
        $chapter = Chapters::require($projectId, $chapterId);
        $prompt = self::prompt($profile, $project, $chapter, $feedback, Researcher::canSearch($profile));

        $plan = Completion::run(
            $profile,
            'overview',
            $prompt['system'],
            $prompt['user'],
            $prompt['research'],
            $prompt['max_searches'],
            $prompt['context'],
            for: ['project_id' => $projectId, 'chapter_id' => $chapterId, 'kind' => 'plan'],
        );
        ChapterPlans::store($projectId, $chapterId, self::unwrap($plan), Research::SOURCE_MODEL);

        return Chapters::require($projectId, $chapterId);
    }

    /**
     * Makes the plan a page is about to need, unless there is one or the
     * course wants none.
     *
     * Two pages of one chapter can be asked for at the same moment - two tabs,
     * a tab and the worker - and a chapter must not be planned and paid for
     * twice. Whoever comes second waits for the first and then finds the plan.
     *
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $project
     */
    public static function ensure(array $profile, array $project, int $chapterId): void
    {
        $projectId = (int)$project['id'];
        $chapter = Chapters::require($projectId, $chapterId);
        if (ChapterPlans::has($chapter) || !ChapterPlans::settings($project, $chapter)['wanted']) {
            return;
        }

        $name = 'plan:' . $chapterId;
        $patience = max(60, Config::int('app.ai_timeout_seconds', 1800));
        $until = time() + $patience;
        while (($owner = Lock::acquire($name, self::LEASE_SECONDS)) === false) {
            if (time() >= $until) {
                throw new HttpException('Another request has been planning this chapter for a long time. Try again shortly.', 409);
            }
            sleep(2);
            Runtime::pulse();
        }

        try {
            if (!ChapterPlans::has(Chapters::require($projectId, $chapterId))) {
                Runtime::keepAlive(
                    static fn(): bool => Lock::renew($name, self::LEASE_SECONDS, $owner),
                    static fn(): array => self::run($profile, $project, $chapterId),
                );
            }
        } catch (HttpException $e) {
            // Said as what it is, and marked: no other page of the chapter can
            // be written either, and each of them would ask for the plan again.
            throw new HttpException(
                'The plan of the chapter "' . (string)$chapter['title'] . '" could not be made, and its pages are written from it. '
                    . $e->getMessage(),
                $e->status(),
                ['plan' => true] + $e->extra(),
            );
        } finally {
            Lock::release($name, $owner);
        }
    }

    /**
     * What every page of the chapter is going to contain besides its text, for
     * a plan that is to place an exercise rather than be surprised by one.
     *
     * @param array<string,bool> $features
     */
    private static function elements(array $features): string
    {
        $names = [];
        foreach (Details::catalogue()['features'] as $key => $spec) {
            if ($spec['group'] === Details::GROUP_PAGE && ($features[$key] ?? false)) {
                $names[] = mb_strtolower((string)$spec['label']);
            }
        }
        return $names === [] ? '' : 'The pages may contain: ' . implode(', ', $names) . '. Plan them only where they help.';
    }

    /** A model asked for Markdown sometimes hands it over inside a fence. */
    private static function unwrap(string $plan): string
    {
        $plan = trim($plan);
        return preg_match('/^```(?:markdown|md)?\R(.*)\R```$/su', $plan, $m) === 1 && !str_contains($m[1], "\n```")
            ? trim($m[1])
            : $plan;
    }
}
