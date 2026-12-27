<?php
declare(strict_types=1);

namespace CourseForge\Mcp\Handlers;

use CourseForge\Ai\CourseContext;
use CourseForge\Ai\PageGenerator;
use CourseForge\Domain\ChapterPlans;
use CourseForge\Domain\Chapters;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Research;
use CourseForge\Domain\Structure;
use CourseForge\Domain\Typesetter;
use CourseForge\Mcp\Args;
use CourseForge\Mcp\Resolve;
use CourseForge\Mcp\Schema;
use CourseForge\Mcp\Scopes;
use CourseForge\Mcp\Tool;
use CourseForge\Security\Actor;
use CourseForge\Support\HttpException;
use CourseForge\Support\Runtime;
use CourseForge\Support\Text;

/**
 * Pages: the two ways one gets written, and everything about reading them.
 *
 * The first way is the one CourseForge 3 was built around and is still the
 * cheapest: `get_page_brief` hands the client the *same* prompt CourseForge
 * would have sent a model itself - the persona, the formatting contract, the
 * content details resolved for that page, the course structure, the page's
 * place in it, what came before and what comes next - the client writes the
 * page, and `write_page` stores it. The writing happens inside the Claude
 * application, on somebody's own subscription, and the server never holds a
 * credential. A course can be half written this way and half by the API and
 * stay coherent, because both carry the same rules.
 *
 * The second is `generate_page`, which has CourseForge call the course's own
 * model. It costs money and it is the right answer when the client is not the
 * thing that should be doing the writing - a page being regenerated in the
 * middle of a batch run, say.
 */
final class PageTools
{
    /** @return array<int,Tool> */
    public static function tools(): array
    {
        return [
            new Tool(
                name: 'get_page_brief',
                scope: Scopes::PAGES,
                title: 'Get the writing brief for a page',
                description: 'For writing or rewriting a single page; to write a whole chapter or course use '
                    . 'get_chapter_brief, which says everything once. The complete writing brief for one page: the system instructions and the user prompt '
                    . 'CourseForge would send a model, the content details resolved for it, and the shared '
                    . 'course context - the course map, in which every page carries the scope it alone teaches, '
                    . 'plus the chapter it belongs to. Write the page from this brief and send the result to '
                    . 'write_page. Omit page_id to be given the next page that has not been written yet. The shared '
                    . 'context is the same for page after page: pass the ids you were given back as known_context, '
                    . 'and while they still match that text is left out of the answer instead of being sent again. '
                    . 'Pass them only while you can still see that text: if your conversation was compacted since, or '
                    . 'you are a subagent, leave known_context out. '
                    . 'Costs nothing: no model is called.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'page_id' => Schema::int('A specific page. Omit for the next unwritten one.'),
                    'feedback' => Schema::text('Revision instructions, when rewriting a page that already has text.'),
                    'known_context' => Schema::string(
                        'The shared_context_id and chapter_context_id you already hold from earlier briefs of this '
                        . 'course, comma-separated. A segment whose id is listed is not repeated; one that has '
                        . 'changed since - an edited outline, the next chapter - is sent again under a new id.'
                    ),
                ],
                required: ['course_id'],
                handler: static fn(Actor $actor, array $args): array => self::pageBrief($actor, Args::of($args)),
                readOnly: true,
                idempotent: true,
                maxResultChars: 500000,
            ),

            new Tool(
                name: 'write_page',
                scope: Scopes::PAGES,
                title: 'Store a written page',
                description: 'Stores the Markdown of one page. The text must follow the brief: GitHub-flavoured '
                    . 'Markdown, no level-1 heading, no raw HTML. Returns how many pages are still unwritten, so a '
                    . 'loop of brief - write - store knows when it is finished.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'page_id' => Schema::int('The page this text belongs to.'),
                    'content' => Schema::text('The finished page, in Markdown.'),
                    'content_hash' => Schema::string(
                        'The content_hash get_page gave you with the text you started from. If somebody has changed the '
                        . 'page since, nothing is stored and you are told. Give it whenever you change a page that has text.'
                    ),
                ],
                required: ['course_id', 'page_id', 'content'],
                handler: static fn(Actor $actor, array $args): array => self::writePage($actor, Args::of($args)),
                destructive: true,
                idempotent: true,
            ),

            new Tool(
                name: 'list_pages',
                scope: Scopes::PAGES,
                title: 'List the pages of a course',
                description: 'Every page of a course in reading order, with its chapter, status, word count and '
                    . 'whether it has been published. Lighter than get_course when all you need is what to write next.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'only' => Schema::enum(
                        'Which pages to return.',
                        ['all', 'written', 'unwritten', 'failed', 'unpublished']
                    ),
                    'chapter_id' => Schema::int('Only the pages of this chapter. Omit for the whole course.'),
                ],
                required: ['course_id'],
                handler: static fn(Actor $actor, array $args): array => self::listPages($actor, Args::of($args)),
                readOnly: true,
                idempotent: true,
                maxResultChars: 500000,
            ),

            new Tool(
                name: 'get_page',
                scope: Scopes::PAGES,
                title: 'Read one page',
                description: 'One page in full: its title, its Markdown, its extra context, its status and where it '
                    . 'sits in the course.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'page_id' => Schema::int('The page to read.'),
                ],
                required: ['course_id', 'page_id'],
                handler: static fn(Actor $actor, array $args): array => self::getPage($actor, Args::of($args)),
                readOnly: true,
                idempotent: true,
            ),

            new Tool(
                name: 'update_page',
                scope: Scopes::PAGES,
                title: 'Edit a page',
                description: 'Changes a page\'s title, its scope, its Markdown, or the extra context that is added '
                    . 'to its brief the next time it is written. Only the fields you give are changed. A new title '
                    . 'or scope also rewrites the stored outline, because both are lines of it and chapters and '
                    . 'pages are matched by title.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'page_id' => Schema::int('The page to change.'),
                    'title' => Schema::string('A new title.'),
                    'scope' => Schema::string(
                        'What this page and no other page teaches, as one line - concepts separated by semicolons. '
                        . 'Every page brief shows every page\'s scope. An empty string removes it.'
                    ),
                    'content' => Schema::text('New Markdown for the page.'),
                    'content_hash' => Schema::string(
                        'The content_hash get_page gave you with the text you started from. If somebody has changed the '
                        . 'page since, nothing is stored and you are told. Give it whenever you change a page that has text.'
                    ),
                    'extra_context' => Schema::text(
                        'Notes that are added to this page\'s brief - things this page in particular must cover, or '
                        . 'must not. They are instructions to the writer, not text that appears on the page.'
                    ),
                ],
                required: ['course_id', 'page_id'],
                handler: static fn(Actor $actor, array $args): array => self::updatePage($actor, Args::of($args)),
                destructive: true,
                idempotent: true,
            ),

            new Tool(
                name: 'update_chapter',
                scope: Scopes::PAGES,
                title: 'Edit a chapter',
                description: 'Changes a chapter\'s title or its description. Renaming a chapter rewrites the stored '
                    . 'outline, because chapters are matched by title.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'chapter_id' => Schema::int('The chapter to change.'),
                    'title' => Schema::string('A new title.'),
                    'description' => Schema::text('A new description. This is part of what the pages are written from.'),
                ],
                required: ['course_id', 'chapter_id'],
                handler: static fn(Actor $actor, array $args): array => self::updateChapter($actor, Args::of($args)),
                idempotent: true,
            ),

            new Tool(
                name: 'generate_page',
                scope: Scopes::PAGES,
                title: 'Have CourseForge write a page',
                description: 'CourseForge calls the course\'s own model and writes one page, start to finish, and '
                    . 'stores it. This is the opposite of get_page_brief: the work happens on the server and is '
                    . 'billed to the profile\'s AI account. It blocks until the page is finished, which on a long '
                    . 'page can take minutes - to write a whole course, use start_run instead. Depending on the quality '
                    . 'level it is more than one request: a chapter without a plan is planned first, with web searches '
                    . 'where the level researches, and a finished page may be checked afterwards.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'page_id' => Schema::int('The page to write. Omit for the next unwritten one.'),
                    'feedback' => Schema::text('Revision instructions, when rewriting a page that already has text.'),
                    'extra_context' => Schema::text(
                        'Notes to store on the page and add to its brief before writing it - things this page in '
                        . 'particular must cover, or must not. Saved with the page, so a later rewrite carries them '
                        . 'too. Omit to leave whatever the page already holds; update_page sets it without spending '
                        . 'anything.'
                    ),
                ],
                required: ['course_id'],
                handler: static fn(Actor $actor, array $args): array => self::generatePage($actor, Args::of($args)),
                destructive: true,
                spends: true,
            ),

            new Tool(
                name: 'fix_typography',
                scope: Scopes::PAGES,
                title: 'Correct the punctuation of what is already written',
                description: 'Sets the quotation marks, apostrophes, ellipses, dashes and spacing of a course, one '
                    . 'chapter or one page the way the course language sets them - German gets „ and “ where the '
                    . 'model wrote " and ", French gets its guillemets and its narrow spaces, an ellipsis becomes '
                    . 'one character and a hyphen between two words becomes a dash. Code, links, formulas, HTML and '
                    . 'anything the author escaped are never touched. Costs nothing: no model is called, the rules '
                    . 'are all in code. page_id wins over chapter_id, which wins over the course, so course_id '
                    . 'alone corrects the whole course. Send preview to be told what would change without changing '
                    . 'it. Running it twice changes nothing the second time.',
                properties: [
                    'course_id' => Schema::courseId(),
                    'chapter_id' => Schema::int('One chapter and its pages. Omit for the whole course.'),
                    'page_id' => Schema::int('One page. Omit for the whole chapter or course.'),
                    'language' => Schema::string(
                        'Set the text as this language instead of the course\'s own.',
                        'Deutsch'
                    ),
                    'preview' => Schema::bool('Report what would change and write nothing.'),
                ],
                required: ['course_id'],
                handler: static fn(Actor $actor, array $args): array => self::fixTypography($actor, Args::of($args)),
                destructive: true,
                idempotent: true,
            ),
        ];
    }

    /* ------------------------------------------------------------- handlers */

    /** @return array<string,mixed> */
    private static function pageBrief(Actor $actor, Args $args): array
    {
        ['project' => $project] = Resolve::course($actor, $args->id());

        // No profile needed: a brief is instructions, not a request to anybody.
        // generatePage below keeps Resolve::profile, because that one spends.
        // See Resolve::profileForBrief.
        $profile = Resolve::profileForBrief($project);

        $page = $args->has('page_id')
            ? Resolve::page($project, $args->id('page_id'))
            : Resolve::nextUnwritten($project);

        // nextUnwritten() answers null for two different situations, and
        // saying "everything is written" for the second is a lie that stops a
        // client dead: it has been told the job is finished before it started.
        if ($page === null && !$args->has('page_id') && Pages::ordered((int)$project['id']) === []) {
            return [
                'done' => false,
                'course_id' => (int)$project['id'],
                'pages' => 0,
                'message' => 'This course has no pages, so there is nothing to write yet. It needs an outline '
                    . 'first: call get_structure_brief to be handed the instructions, design the outline, and store '
                    . 'it with apply_structure.',
                'next' => 'get_structure_brief',
            ];
        }

        if ($page === null) {
            return [
                'done' => true,
                'course_id' => (int)$project['id'],
                'message' => 'Every page of this course is written, or in a run that will write it (list_runs shows one).',
            ];
        }

        $plan = PageGenerator::plan($profile, $project, (int)$page['id'], $args->raw('feedback'));

        // The research decision reaches a connected client as a fact rather
        // than only as a sentence buried in the system instructions, because
        // this is the one consumer that can act on it directly: a client with a
        // search tool of its own searches for free, where CourseForge's own
        // path would be paying its provider per search. The instructions still
        // carry the wording - what to prefer, what to cite, what never to
        // invent - so the two paths ask for the same thing.
        $research = (bool)$plan['research'];
        $maxSearches = (int)$plan['max_searches'];

        $write = 'call write_page with course_id ' . $project['id'] . ' and page_id ' . $page['id'] . '.';

        // The course map and the chapter goal are most of a brief and the
        // same for page after page. A client that already holds the exact
        // text - it names the id it was given - is not sent it again, which
        // for a client writing a whole course in one conversation is the
        // difference between the map filling its context window once and
        // filling it a hundred times. Each id is a hash of its text, so an
        // edited outline gets a new one and the new map is sent.
        $known = Text::splitList((string)$args->raw('known_context'));
        $segment = static function (string $text) use ($known): array {
            $id = CourseContext::id($text);
            $held = $id !== '' && in_array($id, $known, true);
            return [$id, $held
                ? '(unchanged - the text you were given under ' . $id . '. If you cannot see that text any more, call '
                    . 'this again without known_context.)'
                : $text];
        };
        [$courseId, $courseText] = $segment($plan['shared']['course']);
        [$chapterId, $chapterText] = $segment($plan['shared']['chapter']);

        return [
            'course_id' => (int)$project['id'],
            'page_id' => (int)$page['id'],
            'page_title' => (string)$plan['page']['title'],
            'chapter_title' => (string)$plan['page']['chapter_title'],
            'page_scope' => (string)$plan['page']['scope'],
            'shared_context_id' => $courseId,
            'shared_context' => $courseText,
            'chapter_context_id' => $chapterId,
            'chapter_context' => $chapterText,
            // The facts are sent again even when the rest is not. They are the
            // one part whose loss nobody notices: a page written without the
            // map repeats something, a page written without the facts teaches
            // last year's version and reads perfectly well.
            'researched_facts' => str_starts_with($courseText, '(unchanged') ? Research::block($project) : '',
            'system_instructions' => $plan['system'],
            'read_first' => array_map(static fn(array $row): array => [
                'page_id' => (int)$row['id'],
                'title' => (string)$row['title'],
            ], $plan['earlier'] === [] ? [] : array_values(array_filter(
                Pages::outline((int)$project['id']),
                static fn(array $row): bool => (int)$row['chapter_id'] === (int)$page['chapter_id']
                    && (int)$row['idx'] < (int)$plan['page']['idx'] && $row['written'] === true
            ))),
            'writing_brief' => $plan['user'],
            'web_research' => $research,
            'max_searches' => $research ? $maxSearches : 0,
            'next_step' => (!ChapterPlans::has(Chapters::require((int)$project['id'], (int)$page['chapter_id']))
                    && ChapterPlans::settings($project, Chapters::require((int)$project['id'], (int)$page['chapter_id']))['wanted']
                    ? 'This chapter is to be planned before its pages are written and has no plan yet: call '
                        . 'get_chapter_brief with chapter_id ' . (int)$page['chapter_id'] . ' first. '
                    : '')
                . ($plan['earlier'] !== []
                    ? 'This page continues the ones listed under read_first: read them with get_page unless you have '
                        . 'just written them. '
                    : '')
                . ($research
                ? 'This page asks for web research. Search the web first for the current state of the '
                    . 'topic - latest stable versions, current official documentation, recent releases '
                    . 'or deprecations' . ($maxSearches > 0 ? ' (about ' . $maxSearches . ' searches is enough)' : '')
                    . ' - then write the page from the brief above, citing what you actually read in a '
                    . 'closing "## Sources" section. Then ' . $write
                : 'Write the page from the brief above, then ' . $write),
            'reading_order' => 'shared_context, researched_facts, chapter_context, system_instructions, writing_brief. Teach what '
                . 'page_scope names and nothing the course map gives to another page. On the next call pass '
                . 'known_context: "' . implode(', ', array_filter([$courseId, $chapterId])) . '".',
        ];
    }

    /**
     * Refuses to write over text the client has not seen: what somebody saved
     * after it read the page is the newer one.
     *
     * @param array<string,mixed> $page
     */
    private static function assertUnchanged(Args $args, array $page): void
    {
        $hash = $args->str('content_hash');
        if ($hash !== '' && $hash !== Pages::contentHash($page)) {
            throw new HttpException(
                'Somebody has changed this page since you read it, so nothing was stored. Read it again with get_page and '
                . 'make your change in the text that is there now.',
                409
            );
        }
    }

    /** @return array<string,mixed> */
    private static function writePage(Actor $actor, Args $args): array
    {
        ['project' => $project] = Resolve::course($actor, $args->id());
        $page = Resolve::page($project, $args->id('page_id'));
        self::assertUnchanged($args, $page);

        // With the hash given, compared once more in the moment it is written.
        $stored = PageGenerator::store($project, $page, $args->requiredRaw('content'),
            $args->str('content_hash') !== '' ? (string)$page['content'] : null);
        $remaining = self::countPages($project, 'unwritten');

        return [
            'stored' => true,
            'page_id' => (int)$page['id'],
            'title' => $stored['title'],
            'words' => $stored['word_count'],
            'remaining_unwritten' => $remaining,
            'next_step' => $remaining > 0
                ? 'Go on with the next page of the chapter brief you are writing from. When the chapter is done, '
                    . 'get_chapter_brief hands you the next one. Without a chapter brief: get_page_brief, for one page at a time.'
                : 'The course is fully written. publish_course pushes it to BookStack.',
        ];
    }

    /** @return array<string,mixed> */
    private static function listPages(Actor $actor, Args $args): array
    {
        ['project' => $project] = Resolve::course($actor, $args->id());
        $only = $args->enum('only', ['all', 'written', 'unwritten', 'failed', 'unpublished'], 'all');
        $chapterId = $args->has('chapter_id') ? (int)Resolve::chapter($project, $args->id('chapter_id'))['id'] : null;

        $chapters = [];
        foreach (Chapters::ordered((int)$project['id']) as $chapter) {
            $chapters[(int)$chapter['id']] = (string)$chapter['title'];
        }

        $pages = [];
        foreach (Pages::ordered((int)$project['id']) as $page) {
            $written = trim((string)$page['content']) !== '';
            $failed = (string)$page['status'] === 'error';
            $published = $page['bs_id'] !== null;

            $keep = match ($only) {
                'written' => $written,
                'unwritten' => !$written,
                'failed' => $failed,
                'unpublished' => $written && !$published,
                default => true,
            };
            if (!$keep || ($chapterId !== null && (int)$page['chapter_id'] !== $chapterId)) {
                continue;
            }

            $pages[] = [
                'page_id' => (int)$page['id'],
                'chapter_id' => (int)$page['chapter_id'],
                'chapter_title' => $chapters[(int)$page['chapter_id']] ?? '',
                'title' => (string)$page['title'],
                'status' => (string)$page['status'],
                'written' => $written,
                // Text::words, not str_word_count: the latter counts only ASCII
                // words, so a Chinese or Cyrillic page reports zero - and a German
                // one reports roughly double, because it splits on the bytes of
                // every accented letter. This is the count a model reads to decide
                // whether a page has been written.
                //
                // Over the content as it is stored, and NOT through strip_tags.
                // Markdown is not HTML: `List<String>`, `Map<String, Object>` and
                // a written-out `<div class="card">` are prose about code, and
                // strip_tags removes each of them along with everything up to the
                // next `>`. Worse, a single `a<b` with no later `>` anywhere on
                // the page is an unterminated tag, so strip_tags discards the rest
                // of the document: a 2,400-word page reported two words. A count
                // that says a finished page is empty is worse than no count at
                // all - it is an instruction to rewrite work that was never lost.
                // This is also the count get_page and the browser report, and
                // three answers to "how long is this page" have to be one answer.
                'words' => Text::words((string)$page['content']),
                'published' => $published,
                'error' => (string)$page['error'],
            ];
        }

        return ['course_id' => (int)$project['id'], 'filter' => $only, 'count' => count($pages), 'pages' => $pages];
    }

    /** @return array<string,mixed> */
    private static function getPage(Actor $actor, Args $args): array
    {
        ['project' => $project, 'owner' => $owner] = Resolve::course($actor, $args->id());
        $detail = Pages::detail((int)$project['id'], $args->id('page_id'));

        return ['course_id' => (int)$project['id'], 'owner' => $owner, 'page' => $detail];
    }

    /** @return array<string,mixed> */
    private static function updatePage(Actor $actor, Args $args): array
    {
        ['project' => $project, 'owner' => $owner] = Resolve::course($actor, $args->id());
        $page = Resolve::page($project, $args->id('page_id'));
        self::assertUnchanged($args, $page);

        $fields = [];
        if ($args->has('title')) {
            // Stored in the form the outline can carry unchanged. A title with
            // a newline, a leading #, bold markers or a trailing {{tag}} reads
            // back differently from how it was written, and applyStructure
            // matches by title - so it would orphan this page's own text on the
            // next apply. See Structure::canonicalTitle.
            $fields['title'] = Structure::canonicalTitle($args->requiredStr('title'));
            if ($fields['title'] === '') {
                throw HttpException::unprocessable(
                    'That title is empty once the outline format has been applied to it. A title cannot be only '
                    . 'formatting marks or a tag marker.'
                );
            }
        }
        if ($args->has('scope')) {
            // One line by contract: it is a line of the outline.
            $fields['scope'] = Text::tidy($args->raw('scope'));
        }
        if ($args->has('content')) {
            $fields['content'] = $args->raw('content');
            // Text that arrives from outside the generator still has to leave
            // the page in a state the rest of the application understands -
            // the same state the browser and the generator leave it in. This
            // used to write 'done', a status nothing else knows.
            $fields['status'] = trim($fields['content']) === '' ? 'pending' : 'generated';
            $fields['error'] = '';
        }
        if ($args->has('extra_context')) {
            $fields['extra_context'] = $args->raw('extra_context');
        }
        if ($fields === []) {
            throw HttpException::unprocessable('Nothing to change. Give a title, scope, content or extra_context.');
        }

        Pages::update((int)$page['id'], $fields);

        // A rename changes what the outline says, and the outline is what the
        // next generation reads - so they must not be allowed to disagree. A
        // scope is a line of the outline too.
        $resync = isset($fields['title']) || isset($fields['scope']);
        if ($resync) {
            \CourseForge\Domain\Projects::resyncStructure($owner, (int)$project['id']);
        }

        return [
            'updated' => true,
            'page_id' => (int)$page['id'],
            'changed' => array_keys($fields),
            'structure_resynced' => $resync,
        ];
    }

    /** @return array<string,mixed> */
    private static function updateChapter(Actor $actor, Args $args): array
    {
        ['project' => $project, 'owner' => $owner] = Resolve::course($actor, $args->id());
        $chapter = Resolve::chapter($project, $args->id('chapter_id'));

        $fields = [];
        if ($args->has('title')) {
            // Stored in the form the outline can carry unchanged. A title with
            // a newline, a leading #, bold markers or a trailing {{tag}} reads
            // back differently from how it was written, and applyStructure
            // matches by title - so it would orphan this page's own text on the
            // next apply. See Structure::canonicalTitle.
            $fields['title'] = Structure::canonicalTitle($args->requiredStr('title'));
            if ($fields['title'] === '') {
                throw HttpException::unprocessable(
                    'That title is empty once the outline format has been applied to it. A title cannot be only '
                    . 'formatting marks or a tag marker.'
                );
            }
        }
        if ($args->has('description')) {
            $fields['description'] = $args->raw('description');
        }
        if ($fields === []) {
            throw HttpException::unprocessable('Nothing to change. Give a title or a description.');
        }

        Chapters::update((int)$chapter['id'], $fields);
        \CourseForge\Domain\Projects::resyncStructure($owner, (int)$project['id']);

        return ['updated' => true, 'chapter_id' => (int)$chapter['id'], 'changed' => array_keys($fields)];
    }

    /**
     * Corrects the punctuation of text that already exists.
     *
     * The three levels are resolved here rather than in the domain, in the
     * order the tool description promises: a page names its own chapter, so a
     * chapter_id sent beside a page_id that disagrees with it is a mistake
     * worth naming rather than a preference worth guessing at.
     *
     * @return array<string,mixed>
     */
    private static function fixTypography(Actor $actor, Args $args): array
    {
        ['project' => $project, 'owner' => $owner] = Resolve::course($actor, $args->id());

        $chapterId = $args->optionalId('chapter_id');
        $pageId = $args->optionalId('page_id');

        if ($pageId !== null) {
            $page = Resolve::page($project, $pageId);
            if ($chapterId !== null && $chapterId !== (int)$page['chapter_id']) {
                throw HttpException::unprocessable(
                    'Page ' . $pageId . ' belongs to chapter ' . (int)$page['chapter_id'] . ', not chapter '
                    . $chapterId . '. Send page_id alone to correct the page, or chapter_id alone for the chapter.'
                );
            }
            $level = 'page';
            $target = $pageId;
        } elseif ($chapterId !== null) {
            Resolve::chapter($project, $chapterId);
            $level = 'chapter';
            $target = $chapterId;
        } else {
            $level = 'course';
            $target = null;
        }

        // A whole course is many passes over Markdown and none of them needs
        // the session lock the next request is waiting for.
        Runtime::beginLongRequest();

        $result = Typesetter::apply(
            $owner,
            $project,
            $level,
            $target,
            $args->has('language') ? $args->str('language') : null,
            $args->bool('preview')
        );

        return $result + [
            'next_step' => $result['total'] === 0
                ? 'Nothing needed correcting.'
                : ($result['preview']
                    ? 'Call fix_typography again without preview to make these changes.'
                    : 'Corrected pages differ from what was published; publish_course brings the wiki back in step.'),
        ];
    }

    /** @return array<string,mixed> */
    private static function generatePage(Actor $actor, Args $args): array
    {
        ['project' => $project] = Resolve::course($actor, $args->id());
        $profile = Resolve::profile($project);

        $page = $args->has('page_id')
            ? Resolve::page($project, $args->id('page_id'))
            : Resolve::nextUnwritten($project);

        if ($page === null) {
            return [
                'done' => true,
                'message' => 'Every page of this course is written, or in a run that will write it (list_runs shows one).',
            ];
        }

        // Stored before the model is called, exactly as the browser does it:
        // the brief is built from the page as it is in the database, so notes
        // that arrived with this call have to be in it before the call goes
        // out - and they stay on the page afterwards, for the next rewrite.
        if ($args->has('extra_context')) {
            Pages::update((int)$page['id'], ['extra_context' => $args->raw('extra_context')]);
            $page = Resolve::page($project, (int)$page['id']);
        }

        // This call is going to sit on a provider for minutes. Releasing the
        // session lock and the time limit is what stops it from blocking every
        // other request the same account has in flight.
        Runtime::beginLongRequest();

        $result = PageGenerator::run($profile, $project, (int)$page['id'], $args->raw('feedback'));

        return [
            'generated' => true,
            'page_id' => (int)$page['id'],
            'title' => $result['title'] ?? (string)$page['title'],
            'words' => $result['word_count'] ?? 0,
            'remaining_unwritten' => self::countPages($project, 'unwritten'),
        ];
    }

    /* -------------------------------------------------------------- helpers */

    /** @param array<string,mixed> $project */
    private static function countPages(array $project, string $which): int
    {
        $count = 0;
        foreach (Pages::ordered((int)$project['id']) as $page) {
            $written = trim((string)$page['content']) !== '';
            if (($which === 'unwritten' && !$written) || ($which === 'written' && $written)) {
                $count++;
            }
        }
        return $count;
    }
}
