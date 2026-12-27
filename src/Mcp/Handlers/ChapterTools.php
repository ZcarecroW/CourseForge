<?php
declare(strict_types=1);

namespace CourseForge\Mcp\Handlers;

use CourseForge\Ai\ChapterPlanner;
use CourseForge\Ai\PageGenerator;
use CourseForge\Ai\PageReviewer;
use CourseForge\Ai\Researcher;
use CourseForge\Domain\ChapterPlans;
use CourseForge\Domain\Chapters;
use CourseForge\Domain\Details;
use CourseForge\Domain\Overlaps;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Research;
use CourseForge\Domain\UsageLog;
use CourseForge\Mcp\Args;
use CourseForge\Mcp\Resolve;
use CourseForge\Mcp\Schema;
use CourseForge\Mcp\Scopes;
use CourseForge\Mcp\Tool;
use CourseForge\Security\Actor;
use CourseForge\Support\Audit;
use CourseForge\Support\HttpException;
use CourseForge\Support\Runtime;

/**
 * Writing a course a chapter at a time.
 *
 * `get_page_brief` hands out one page. For a client writing a whole course
 * that has two costs nobody sees. The instructions travel again with every
 * page; and a conversation that goes on for a hundred pages does not fit a
 * model's context, so the client summarises what is behind it and carries on -
 * with the researched facts and the course map among the things summarised
 * away, while CourseForge goes on being told that the client still has them.
 * The later half of a course was written without its research that way.
 *
 * A chapter is the right size instead. Everything its pages need fits one
 * answer; the client that writes page three has just written page two and
 * needs nobody to tell it what is in it; and at the end of the chapter nothing
 * has to be remembered, because the next brief brings everything again. So a
 * chapter can be handed to a fresh context, and to a subagent.
 *
 * The rest of the file is what belongs to that way of working: storing the
 * plan a chapter is written from, finding what the finished pages repeat, and
 * the same three jobs done by CourseForge's own model for whoever wants to pay
 * for them instead.
 */
final class ChapterTools
{
    /** How many pairs find_overlaps lists: the strongest, and enough for one sitting. */
    private const MAX_PAIRS = 60;

    /** @return array<int,Tool> */
    public static function tools(): array
    {
        return [
            new Tool(
                name: 'get_chapter_brief',
                scope: Scopes::PAGES,
                title: 'Get everything needed to write a chapter',
                description: 'The way to write a course yourself: one answer with everything the pages of one chapter '
                    . 'need - the researched facts, the course map, the chapter and its plan, the writing '
                    . 'instructions, and a brief for every page of the chapter that has no text yet. Write the pages '
                    . 'in the order given, each as the continuation of the one before, and store each with '
                    . 'write_page. Omit chapter_id for the next chapter with unwritten pages. If the course plans its '
                    . 'chapters and this one has no plan yet, the answer is the assignment for the plan instead: make '
                    . 'it, send it to store_chapter_plan, and call this again. Nothing from an earlier chapter has to '
                    . 'be remembered, so every chapter can be given to a fresh context or a subagent of its own. '
                    . 'Costs nothing: no model is called.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'chapter_id' => Schema::int('A specific chapter. Omit for the next one with unwritten pages.'),
                ],
                required: ['course_id'],
                handler: static fn(Actor $actor, array $args): array => self::brief($actor, Args::of($args)),
                readOnly: true,
                idempotent: true,
                maxResultChars: 500000,
            ),

            new Tool(
                name: 'store_chapter_plan',
                scope: Scopes::PAGES,
                title: 'Store the plan of a chapter',
                description: 'Stores the chapter plan get_chapter_brief asked for: the facts to teach from, and for '
                    . 'each page what it introduces, builds on, contains and leaves out. Every page of the chapter is '
                    . 'written from it, by you or by CourseForge\'s own model, so it is where facts and examples are '
                    . 'divided between the pages. Replaces the plan the chapter had; an empty text clears it.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'chapter_id' => Schema::int('The chapter the plan is for.'),
                    'plan' => Schema::text(
                        'The plan as Markdown, with one "## Page: <title>" part per page. Anything past '
                        . number_format(ChapterPlans::MAX_CHARS) . ' characters is cut at the end of a line.'
                    ),
                ],
                required: ['course_id', 'chapter_id', 'plan'],
                handler: static fn(Actor $actor, array $args): array => self::storePlan($actor, Args::of($args)),
                destructive: true,
                idempotent: true,
            ),

            new Tool(
                name: 'get_chapter_plans',
                scope: Scopes::PAGES,
                title: 'See which chapters are planned',
                description: 'Every chapter of a course with its plan status: whether it has a plan, whether the '
                    . 'chapter\'s pages have changed since, and how many of them are written. With chapter_id, the '
                    . 'full text of that chapter\'s plan as well. Costs nothing.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'chapter_id' => Schema::int('Also return this chapter\'s plan in full.'),
                ],
                required: ['course_id'],
                handler: static fn(Actor $actor, array $args): array => self::plans($actor, Args::of($args)),
                readOnly: true,
                idempotent: true,
            ),

            new Tool(
                name: 'find_overlaps',
                scope: Scopes::PAGES,
                title: 'Find passages the course explains twice',
                description: 'Compares every written page of a course with every other and lists the passages two of '
                    . 'them share, the strongest first - across chapters, where nobody writing one chapter would '
                    . 'notice. It compares vocabulary and copied wording, so it finds candidates rather than '
                    . 'mistakes: a page may recall something on purpose. Read both passages; where the later page '
                    . 'explains the point again, shorten it to a sentence that names the earlier page, with get_page '
                    . 'and write_page. Costs nothing: no model is called.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'page_id' => Schema::int('Only what this page repeats from pages before it.'),
                ],
                required: ['course_id'],
                handler: static fn(Actor $actor, array $args): array => self::overlaps($actor, Args::of($args)),
                readOnly: true,
                idempotent: true,
                maxResultChars: 100000,
            ),

            new Tool(
                name: 'get_usage',
                scope: Scopes::COURSES,
                title: 'See what writing a course has used',
                description: 'The tokens and web searches CourseForge\'s own requests for a course have used so far, as '
                    . 'the providers counted them: by kind - briefing, outline, chapter plans, pages, checks - and per '
                    . 'page on average. Work you do yourself over this connection is not in it, because it is not '
                    . 'CourseForge that pays for it. Costs nothing.',
                properties: ['course_id' => Schema::courseId()],
                required: ['course_id'],
                handler: static function (Actor $actor, array $args): array {
                    ['project' => $project] = Resolve::course($actor, Args::of($args)->id());
                    return ['course_id' => (int)$project['id']] + UsageLog::summary((int)$project['id']);
                },
                readOnly: true,
                idempotent: true,
            ),

            new Tool(
                name: 'generate_chapter_plan',
                scope: Scopes::PAGES,
                title: 'Have CourseForge plan a chapter',
                description: 'CourseForge calls the course\'s outline model and plans one chapter, with web searches '
                    . 'where the course asks for researched plans. The opposite of get_chapter_brief, which hands the '
                    . 'planning to you. It blocks until the plan is there, which can take minutes. A run plans the '
                    . 'chapters it needs by itself, so this is for looking at a plan before its pages are written.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'chapter_id' => Schema::int('The chapter to plan.'),
                    'feedback' => Schema::text('What to change, when the chapter already has a plan.'),
                ],
                required: ['course_id', 'chapter_id'],
                handler: static fn(Actor $actor, array $args): array => self::generatePlan($actor, Args::of($args)),
                destructive: true,
                spends: true,
            ),

            new Tool(
                name: 'generate_research',
                // Not in the research group: that one has never spent anything,
                // and connections were made with it on that understanding.
                scope: Scopes::STRUCTURE,
                title: 'Have CourseForge research a course',
                description: 'CourseForge calls the course\'s outline model, lets it search the web, and stores the '
                    . 'course briefing. The opposite of get_research_brief, which hands the research to you. Needs a '
                    . 'model with a web search: Anthropic, Google, OpenAI or OpenRouter. Replaces the briefing the '
                    . 'course had.',
                properties: ['course_id' => Schema::courseId()],
                required: ['course_id'],
                handler: static fn(Actor $actor, array $args): array => self::generateResearch($actor, Args::of($args)),
                destructive: true,
                spends: true,
            ),

            new Tool(
                name: 'check_page',
                scope: Scopes::PAGES,
                title: 'Have CourseForge check a page',
                description: 'CourseForge calls the course\'s page model and corrects one written page: statements and '
                    . 'code that contradict the researched facts, and passages that repeat an earlier page. Only the '
                    . 'passages concerned are replaced, and the answer lists them. A page with neither is not sent to '
                    . 'the model and costs nothing.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'page_id' => Schema::int('The page to check.'),
                    'facts' => Schema::bool('Compare with the researched facts. On when omitted.'),
                    'overlaps' => Schema::bool('Look for passages repeated from earlier pages. On when omitted.'),
                ],
                required: ['course_id', 'page_id'],
                handler: static fn(Actor $actor, array $args): array => self::check($actor, Args::of($args)),
                destructive: true,
                spends: true,
            ),
        ];
    }

    /* ------------------------------------------------------------- handlers */

    /** @return array<string,mixed> */
    private static function brief(Actor $actor, Args $args): array
    {
        ['project' => $project] = Resolve::course($actor, $args->id());
        $projectId = (int)$project['id'];
        $profile = Resolve::profileForBrief($project);
        Pages::releaseLost($projectId);
        $rows = Pages::outline($projectId);

        if ($rows === []) {
            return [
                'done' => false,
                'course_id' => $projectId,
                'message' => 'This course has no pages, so there is nothing to write yet. It needs an outline first: '
                    . 'call get_structure_brief, design the outline, and store it with apply_structure.',
                'next_tool' => 'get_structure_brief',
            ];
        }

        $open = static fn(array $row): bool => $row['written'] !== true
            && !in_array((string)$row['status'], Pages::BUSY, true);
        $chapterId = $args->intOrNull('chapter_id');
        if ($chapterId === null) {
            $chapterId = (int)(array_values(array_filter($rows, $open))[0]['chapter_id'] ?? 0);
            if ($chapterId === 0) {
                return [
                    'done' => true,
                    'course_id' => $projectId,
                    'message' => 'Every page of this course is written or being written. find_overlaps shows, without '
                        . 'any cost, whether two pages explain the same thing.',
                    'next_tool' => 'find_overlaps',
                ];
            }
        }
        $chapter = Resolve::chapter($project, $chapterId);
        $pages = array_values(array_filter($rows, static fn(array $row): bool => (int)$row['chapter_id'] === $chapterId));

        $head = [
            'course_id' => $projectId,
            'chapter_id' => $chapterId,
            'chapter' => ((int)$chapter['idx'] + 1) . '. ' . $chapter['title'],
        ];

        if (!ChapterPlans::has($chapter) && ChapterPlans::settings($project, $chapter)['wanted']) {
            return $head + self::planningBrief($profile, $project, $chapter);
        }

        if (ChapterPlans::isOutdated($chapter, $pages)) {
            $without = ChapterPlans::without(ChapterPlans::of($chapter), $pages);
            $head['plan_outdated'] = 'The pages of this chapter, or what they teach, have changed since it was planned.'
                . ($without === [] ? '' : ' The plan has no part for: ' . implode(', ', $without) . '.')
                . ' Correct it with store_chapter_plan before you write, or go by the scopes where the two disagree.';
        }

        $toWrite = array_values(array_filter($pages, $open));
        if ($toWrite === []) {
            return $head + [
                'done' => true,
                'message' => 'No page of this chapter is waiting to be written. Omit chapter_id for the next chapter '
                    . 'that has one, or use get_page_brief to rewrite a page.',
            ];
        }

        $common = null;
        $briefs = [];
        foreach ($toWrite as $row) {
            $plan = PageGenerator::plan($profile, $project, (int)$row['id']);
            $common ??= $plan;
            $briefs[] = [
                'page_id' => (int)$row['id'],
                'title' => (string)$row['title'],
                'brief' => $plan['user'],
                'web_research' => $plan['research'],
                'max_searches' => $plan['research'] ? $plan['max_searches'] : 0,
            ] + ($plan['system'] !== $common['system'] ? ['instructions_for_this_page' => $plan['system']] : []);
        }
        $written = array_values(array_filter($pages, static fn(array $row): bool => $row['written'] === true));
        $left = count(array_unique(array_map(
            static fn(array $row): int => (int)$row['chapter_id'],
            array_filter($rows, $open)
        ))) - 1;

        return $head + [
            'stage' => 'write',
            'course_context' => $common['shared']['course'],
            'chapter_context' => $common['shared']['chapter'],
            'instructions' => $common['system'],
            'pages' => $briefs,
            'already_written' => array_map(static fn(array $row): array => [
                'page_id' => (int)$row['id'],
                'title' => (string)$row['title'],
            ], $written),
            'next_step' => ($written !== []
                    ? 'Read the pages listed under already_written with get_page first, so that you continue them. '
                    : '')
                . 'Write the ' . count($briefs) . ' page(s) in this order. Each follows the instructions, its own brief '
                . 'and its part of the chapter plan, takes names and examples over from the page before it, and does '
                . 'not explain again what that page explained. The researched facts are newer than what you remember: '
                . 'teach from them.'
                . (in_array(true, array_column($briefs, 'web_research'), true)
                    ? ' Pages with web_research are looked up on the web before they are written, and end with a '
                        . '"## Sources" list of what you read.'
                    : '')
                . ' Store each page with write_page as soon as it is finished. '
                . ($left > 0
                    ? 'Then call get_chapter_brief again without chapter_id: ' . $left . ' more chapter(s) wait. Nothing '
                        . 'from this chapter is needed for the next one, so give each chapter to a fresh context if '
                        . 'you can - a subagent that is told only the course_id and to call get_chapter_brief.'
                    : 'This is the last chapter with unwritten pages. Then call find_overlaps.'),
            'next_tool' => 'write_page',
        ];
    }

    /**
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $project
     * @param array<string,mixed> $chapter
     * @return array<string,mixed>
     */
    private static function planningBrief(array $profile, array $project, array $chapter): array
    {
        $prompt = ChapterPlanner::prompt($profile, $project, $chapter);
        return [
            'stage' => 'plan',
            'course_context' => implode("\n\n", $prompt['context']),
            'instructions' => $prompt['system'],
            'request' => $prompt['user'],
            'web_research' => $prompt['research'],
            'max_searches' => $prompt['research'] ? $prompt['max_searches'] : 0,
            'max_characters' => ChapterPlans::MAX_CHARS,
            'next_step' => 'This chapter is planned before it is written. '
                . ($prompt['research']
                    ? 'Search the web with your own tools first'
                        . ($prompt['max_searches'] > 0 ? ' (about ' . $prompt['max_searches'] . ' searches)' : '')
                        . ' and read the current documentation of what the chapter teaches; the plan has to carry the '
                        . 'exact names, signatures and short code excerpts its pages will teach. Then write'
                    : 'Write')
                . ' the plan as the instructions describe and send it to store_chapter_plan with course_id '
                . (int)$project['id'] . ' and chapter_id ' . (int)$chapter['id'] . '. After that, call '
                . 'get_chapter_brief with the same chapter_id for the pages.',
            'next_tool' => 'store_chapter_plan',
        ];
    }

    /** @return array<string,mixed> */
    private static function storePlan(Actor $actor, Args $args): array
    {
        ['project' => $project] = Resolve::course($actor, $args->id());
        $chapter = Resolve::chapter($project, $args->id('chapter_id'));
        if (!$args->has('plan')) {
            throw HttpException::unprocessable('store_chapter_plan needs a "plan". Send an empty text to clear the plan.');
        }

        $result = ChapterPlans::store((int)$project['id'], (int)$chapter['id'], $args->raw('plan'), Research::SOURCE_CLIENT);
        Audit::record(
            $actor->username,
            $result['stored'] ? 'chapter.plan' : 'chapter.plan.clear',
            $project['name'] . ' / ' . $chapter['title'],
            $result['characters'] . ' characters',
            'mcp'
        );

        return [
            'course_id' => (int)$project['id'],
            'chapter_id' => (int)$chapter['id'],
            'missing_pages' => $result['stored'] ? self::missing($project, (int)$chapter['id']) : [],
        ] + $result + [
            'next_step' => $result['stored']
                ? ($result['truncated'] ? 'The plan was longer than allowed and was cut at the end of a line. ' : '')
                    . 'Call get_chapter_brief with this chapter_id for the briefs of its pages. If missing_pages names '
                    . 'any, those pages have no part of their own in the plan: add one and store the plan again.'
                : 'The plan was cleared.',
            'next_tool' => 'get_chapter_brief',
        ];
    }

    /**
     * Pages of the chapter the plan has no part for. A title the plan does not
     * carry word for word is a page that will not find its instructions.
     *
     * @param array<string,mixed> $project
     * @return string[]
     */
    private static function missing(array $project, int $chapterId): array
    {
        return ChapterPlans::without(
            ChapterPlans::of(Chapters::require((int)$project['id'], $chapterId)),
            array_filter(Pages::outline((int)$project['id']), static fn(array $row): bool => (int)$row['chapter_id'] === $chapterId)
        );
    }

    /** @return array<string,mixed> */
    private static function plans(Actor $actor, Args $args): array
    {
        ['project' => $project] = Resolve::course($actor, $args->id());
        $chapterId = $args->intOrNull('chapter_id');
        return [
            'course_id' => (int)$project['id'],
            'quality_level' => Details::levelOf(...Projects::chain($project)),
            'chapters' => ChapterPlans::overview($project),
        ] + ($chapterId !== null ? ['plan' => ChapterPlans::of(Resolve::chapter($project, $chapterId))] : []);
    }

    /** @return array<string,mixed> */
    private static function overlaps(Actor $actor, Args $args): array
    {
        ['project' => $project] = Resolve::course($actor, $args->id());
        $pageId = $args->intOrNull('page_id');
        if ($pageId !== null) {
            Resolve::page($project, $pageId);
        }
        $pairs = array_map(static function (array $pair): array {
            unset($pair['page']['text'], $pair['earlier']['text']);
            return $pair;
        }, Overlaps::find((int)$project['id'], $pageId, self::MAX_PAIRS + 1));
        $more = count($pairs) > self::MAX_PAIRS;
        $pairs = array_slice($pairs, 0, self::MAX_PAIRS);

        return [
            'course_id' => (int)$project['id'],
            'count' => count($pairs),
            'there_are_more' => $more,
            'overlaps' => $pairs,
            'how_to_read' => '"page" is the later of the two in reading order and "earlier" the one the reader has met by '
                . 'then. score runs from 0 to 1; copied means whole runs of words are the same.',
            'next_step' => $pairs === []
                ? 'No two pages explain the same thing in similar words.'
                : 'Read each pair. Where the later page explains the point again, replace the passage with a sentence '
                    . 'that names the earlier page and keep only what is new: get_page, then write_page.',
        ];
    }

    /** @return array<string,mixed> */
    private static function generatePlan(Actor $actor, Args $args): array
    {
        ['project' => $project] = Resolve::course($actor, $args->id());
        $chapter = Resolve::chapter($project, $args->id('chapter_id'));
        $profile = Resolve::profile($project);
        Runtime::beginLongRequest();
        $chapter = ChapterPlanner::run($profile, $project, (int)$chapter['id'], $args->raw('feedback'));
        return [
            'course_id' => (int)$project['id'],
            'chapter_id' => (int)$chapter['id'],
            'plan' => ChapterPlans::of($chapter),
            'next_step' => 'Every page of this chapter is written from this plan from now on. store_chapter_plan '
                . 'replaces it with an edited version.',
        ];
    }

    /** @return array<string,mixed> */
    private static function generateResearch(Actor $actor, Args $args): array
    {
        ['project' => $project] = Resolve::course($actor, $args->id());
        $profile = Resolve::profile($project);
        Runtime::beginLongRequest();
        $project = Researcher::run($profile, $project);
        return [
            'course_id' => (int)$project['id'],
            'findings' => Research::of($project),
            'next_step' => 'The outline, the chapter plans and every page are written against these findings from now on.',
        ];
    }

    /** @return array<string,mixed> */
    private static function check(Actor $actor, Args $args): array
    {
        ['project' => $project] = Resolve::course($actor, $args->id());
        $page = Resolve::page($project, $args->id('page_id'));
        $profile = Resolve::profile($project);
        Runtime::beginLongRequest();
        $result = PageReviewer::run(
            $profile,
            $project,
            (int)$page['id'],
            $args->bool('facts', true),
            $args->bool('overlaps', true),
        );
        return ['course_id' => (int)$project['id'], 'page_id' => (int)$page['id']] + $result + [
            'next_step' => $result['changes'] === []
                ? 'Nothing on this page had to be corrected.'
                : count($result['changes']) . ' passage(s) were replaced; get_page shows the page as it is now.',
        ];
    }
}
