<?php
declare(strict_types=1);

namespace CourseForge\Ai\Run;

use CourseForge\Ai\Completion;
use CourseForge\Ai\ModelId;
use CourseForge\Ai\PageReviewer;
use CourseForge\Ai\Provider\BatchCapable;
use CourseForge\Ai\Provider\Providers;
use CourseForge\Domain\ChapterPlans;
use CourseForge\Domain\Chapters;
use CourseForge\Domain\Details;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Runs;
use CourseForge\Support\Config;
use CourseForge\Support\HttpException;
use CourseForge\Support\Meta;
use CourseForge\Support\Runtime;
use CourseForge\Support\Text;
use Throwable;

/**
 * Starting, watching and stopping a generation run.
 *
 * One entry point for both ways of writing a course, because from the outside
 * they are the same thing: you ask for a set of pages, you close the browser,
 * you come back and they are written. Which of the two happens depends on the
 * model - a `:batch` model goes to the provider's queue at half price, anything
 * else is written by CourseForge's own cron worker.
 *
 * The distinction that matters is not batch versus live, it is *browser versus
 * server*. The Content tab can still write pages itself, one request at a time,
 * and that is the right thing for three pages you are watching. A run is for
 * the other case: five hundred pages, overnight, with the laptop shut.
 */
final class RunManager
{
    /**
     * Starts a run over the given pages and returns its summary.
     *
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $project
     * @param array<int,int> $pageIds
     * @param string $mode '' to choose from the model, or an explicit mode
     * @return array<string,mixed>
     */
    public static function start(string $username, array $profile, array $project, array $pageIds, string $mode = ''): array
    {
        $projectId = (int)$project['id'];
        $config = Completion::modelConfig($profile, 'page');
        $provider = Providers::fromProfile($profile, $config['ai_id']);

        $pageIds = array_values(array_unique(array_map('intval', $pageIds)));
        if ($pageIds === []) {
            throw HttpException::unprocessable('Select at least one page.');
        }

        $mode = $mode !== '' ? $mode : (ModelId::isBatch($config['model']) ? Runs::MODE_BATCH : Runs::MODE_LIVE);

        if ($mode === Runs::MODE_BATCH) {
            if (!$provider instanceof BatchCapable || !$provider->supportsBatch()) {
                throw HttpException::unprocessable(
                    $provider->label() . ' has no batch queue. Remove the ":batch" suffix from the page model, '
                    . 'or run it in the background instead.'
                );
            }
            // The row count is only the first of two bounds; the byte ceiling
            // is the chunker's business, and it is usually the one that binds.
            $limits = $provider->batchLimits();
            if (count($pageIds) > $limits->maxRequests) {
                throw HttpException::unprocessable(
                    'That is more pages than ' . $provider->label() . ' accepts in one batch ('
                    . number_format($limits->maxRequests) . ').'
                );
            }
        } elseif (!self::cronConfigured()) {
            throw HttpException::unprocessable(
                'A background run needs the scheduler. Set app.cron_token in data/config.json and have your host '
                . 'call /cron.php once a minute - see the documentation. Until then, use "write them now" instead.'
            );
        }

        // The model on the wire never carries the suffix: it is CourseForge's
        // marker for "use the queue", not part of any provider's model id.
        $model = ModelId::base($config['model']);

        $rows = [];
        $chains = $mode === Runs::MODE_LIVE ? self::chains($project) : [];
        Pages::releaseLost($projectId);
        foreach (self::inCourseOrder($projectId, $pageIds) as $page) {
            if ((string)$page['status'] === 'generating') {
                throw HttpException::unprocessable(
                    '"' . (string)$page['title'] . '" is being written at this moment. Wait for it, or leave it out of this run.'
                );
            }
            $rows[] = [
                'page_id' => (int)$page['id'],
                'custom_id' => self::customId((int)$page['id']),
                'title' => (string)$page['title'],
                'chain' => $chains[(int)$page['chapter_id']] ?? null,
            ];
        }
        $pageIds = array_column($rows, 'page_id');

        // A queued page is written from its chapter's plan and nothing else it
        // could learn from its neighbours, so the plans have to be there before
        // the batch is sent. That is one request per chapter and too long for
        // whoever pressed the button to wait for: the worker makes them and
        // then sends the batch.
        $unplanned = $mode === Runs::MODE_BATCH ? self::unplannedChapters($project, $pageIds) : [];
        if ($unplanned !== [] && !self::cronConfigured()) {
            throw HttpException::unprocessable(
                count($unplanned) . ' of these chapters have no plan yet, and a batch is written from the plans. '
                . 'Plan the chapters first (Details, Chapter plans), or set up the scheduler, which then plans '
                . 'them before it sends the batch.'
            );
        }

        // Claim the pages first, so two tabs cannot start the same work twice
        // and a failed submission cannot leave a batch nobody is tracking.
        $runId = Runs::reserve($username, $projectId, (int)($project['profile_id'] ?? 0) ?: null, 'page', [
            'mode' => $mode,
            'provider' => $provider->kind(),
            'ai_id' => $config['ai_id'],
            'model' => $model,
            'options' => $unplanned !== [] ? ['prepare' => true, 'plans' => count($unplanned)] : [],
        ], $rows);

        // A live run's pages are marked queued before the run is opened, not
        // after. The worker writes only a page that is still queued - one that
        // has left that state was written some other way and is not this run's
        // to overwrite - and the moment Runs::start() returns, a worker in
        // another process may already be asking for it. Marking afterwards let
        // a fast worker find its page still 'pending' and set it aside as
        // written elsewhere, or finish it and then have this loop stamp
        // 'queued' back over the finished page.
        //
        // A batch is marked first for a reason of its own. Sending it takes a
        // while, and marked afterwards, a page somebody edited in that time was
        // put back to 'queued' and its new text overwritten the next day.
        $before = [];
        foreach ($pageIds as $pageId) {
            $page = Pages::require($projectId, $pageId);
            $before[$pageId] = ['status' => (string)$page['status'], 'error' => (string)$page['error']];
            Pages::update($pageId, ['status' => 'queued', 'error' => '']);
        }

        try {
            if ($unplanned !== []) {
                // Left as it is, preparing: BatchDriver::prepareNext() takes over.
                Projects::touch($projectId);
                return Runs::summary(Runs::require($username, $runId));
            }
            if ($mode === Runs::MODE_BATCH) {
                /** @var BatchCapable $provider */
                BatchDriver::submit($runId, $provider, $profile, $project, $pageIds, $model);
            } else {
                // Nothing to send: the worker builds each prompt when it picks
                // the page up, so an edit made after queueing is still honoured.
                Runs::start($runId);
            }
        } catch (Throwable $e) {
            Runs::discard($runId);
            foreach ($before as $pageId => $fields) {
                Pages::updateWhile($pageId, ['queued'], $fields);
            }
            throw $e;
        }
        Projects::touch($projectId);

        return Runs::summary(Runs::require($username, $runId));
    }

    /**
     * Where a run stands. Only a batch run has anything to ask a provider.
     *
     * @return array<string,mixed>
     */
    public static function poll(string $username, int $runId): array
    {
        $run = Runs::require($username, $runId);

        if ((string)$run['mode'] === Runs::MODE_LIVE) {
            // The worker keeps the rows current; the only thing left is to
            // notice when the last page has landed.
            if (!Runs::isTerminal((string)$run['status'])) {
                Runs::closeIfDone($runId);
            }
            return Runs::summary(Runs::require($username, $runId));
        }

        return BatchDriver::poll($username, $runId);
    }

    /** @return array<int,array<string,mixed>> */
    public static function pollAll(string $username): array
    {
        $summaries = [];
        foreach (Runs::open($username) as $open) {
            try {
                $summaries[] = self::poll($username, (int)$open['id']);
            } catch (Throwable $e) {
                Runs::update((int)$open['id'], ['error' => mb_substr($e->getMessage(), 0, 500), 'polled_at' => time()]);
                $summaries[] = Runs::summary(Runs::require($username, (int)$open['id']));
            }
        }
        return $summaries;
    }

    /**
     * Stops a run and releases its pages.
     *
     * @return array<string,mixed>
     */
    public static function cancel(string $username, int $runId): array
    {
        $run = Runs::require($username, $runId);
        if (Runs::isTerminal((string)$run['status'])) {
            return Runs::summary($run);
        }

        if ((string)$run['mode'] === Runs::MODE_BATCH) {
            return BatchDriver::cancel($username, $runId);
        }

        // The run is closed before its pages are released, not after. Both the
        // worker asking for its next page and the requeue a worker's failure
        // makes read the run's status, so releasing first leaves a window in
        // which either can put a page back into a run that is one statement away
        // from ending - and a page queued against an ended run is a page no run
        // can claim again. Closing first shuts that window: from here on nothing
        // can enter the run, and what is left to do is release what it holds.
        Runs::update($runId, ['status' => Runs::CANCELED, 'finished_at' => time()]);

        // A page a worker already holds is left alone: it will finish, find its
        // item is no longer claimed, and keep the text it produced rather than
        // throwing away work that was already paid for. The driver ends that
        // item when the worker reports back, and the scheduler's stale-claim
        // sweep does it when the worker never does.
        foreach (Runs::pendingItems($runId) as $item) {
            if (!Runs::settleItem($runId, (string)$item['custom_id'], 'canceled', 'Stopped before this page was written.', Runs::ITEM_PENDING)) {
                continue;
            }
            Pages::release((int)$item['page_id']);
        }

        Projects::touch((int)$run['project_id']);

        return Runs::summary(Runs::require($username, $runId));
    }

    /**
     * Stops what a provider is still writing for courses that are about to go.
     *
     * With the course its runs go too, and nobody asks about a batch any more:
     * it was written to the end, paid for, and never collected. So it is
     * stopped first - as far as the provider lets it. What cannot be stopped is
     * said and does not keep the course: somebody who deletes one is not going
     * to wait a day for a batch they no longer want.
     *
     * A live run needs none of this. It ends with its rows.
     *
     * @return string[] what is still running somewhere, in words
     */
    public static function withdraw(string $username, ?int $projectId = null): array
    {
        $notes = [];
        foreach (Runs::open($username, Runs::MODE_BATCH) as $run) {
            if ($projectId !== null && (int)$run['project_id'] !== $projectId) {
                continue;
            }
            try {
                $answer = BatchDriver::cancel($username, (int)$run['id']);
                $stopped = ($answer['canceled'] ?? true) !== false;
            } catch (Throwable $e) {
                Runtime::log('run.withdraw', $e);
                $stopped = false;
            }
            if (!$stopped && (string)$run['remote_id'] !== '') {
                $notes[] = 'A batch of ' . Text::count(count(Runs::items((int)$run['id'])), 'page') . ' could not be stopped at the provider ('
                    . (string)$run['model'] . '). It is written to the end there and paid for, and nobody collects it.';
            }
        }
        return $notes;
    }

    /* ------------------------------------------------------------ internals */

    /**
     * Anthropic accepts 1-64 characters of letters, digits, hyphen and
     * underscore, the narrowest of the vocabularies in play - so every run uses
     * ids in that shape, batch or not.
     */
    public static function customId(int $pageId): string
    {
        return 'cf-page-' . $pageId;
    }

    /**
     * Has the worker check pages that are already written, where the course
     * asks for a check. The pages of a batch arrive all at once and are
     * checked here; a page written live is checked as it is written.
     *
     * @param array<string,mixed> $project
     * @param int[] $pageIds
     * @return int|null the run, or null when there is nothing to check
     */
    public static function startReview(string $username, array $project, array $pageIds): ?int
    {
        if (!self::cronConfigured()) {
            return null;
        }
        $profile = Profiles::data($username, (int)($project['profile_id'] ?? 0));
        $config = Completion::modelConfig($profile, 'page');
        $rows = [];
        foreach (self::inCourseOrder((int)$project['id'], $pageIds) as $row) {
            $wanted = PageReviewer::wanted($project, Pages::require((int)$project['id'], (int)$row['id']));
            if ($wanted['facts'] || $wanted['overlaps']) {
                $rows[] = [
                    'page_id' => (int)$row['id'],
                    'custom_id' => self::customId((int)$row['id']),
                    'title' => (string)$row['title'],
                ];
            }
        }
        if ($rows === []) {
            return null;
        }
        $runId = Runs::reserve($username, (int)$project['id'], (int)$project['profile_id'], Runs::SLOT_REVIEW, [
            'mode' => Runs::MODE_LIVE,
            'provider' => Providers::fromProfile($profile, $config['ai_id'])->kind(),
            'ai_id' => $config['ai_id'],
            'model' => ModelId::base($config['model']),
        ], $rows);
        Runs::start($runId);
        return $runId;
    }

    /**
     * The pages in reading order. A course is written front to back whatever
     * order somebody ticked the pages in.
     *
     * @param int[] $pageIds
     * @return array<int,array<string,mixed>> Pages::outline() rows
     */
    private static function inCourseOrder(int $projectId, array $pageIds): array
    {
        $rows = array_values(array_filter(
            Pages::outline($projectId),
            static fn(array $row): bool => in_array((int)$row['id'], $pageIds, true)
        ));
        if (count($rows) !== count(array_unique($pageIds))) {
            throw HttpException::notFound('Page not found.');
        }
        return $rows;
    }

    /**
     * The chapters whose pages have to be written one after another: those
     * that are planned first, or whose pages read the ones before them.
     *
     * @param array<string,mixed> $project
     * @return array<int,int> chapter id => chain
     */
    private static function chains(array $project): array
    {
        $chains = [];
        foreach (Chapters::ordered((int)$project['id']) as $chapter) {
            $features = Details::resolve(...Projects::chain($project, Chapters::settings($chapter)))['features'];
            if (($features['previous_pages'] ?? false) || ($features['chapter_plans'] ?? false)) {
                $chains[(int)$chapter['id']] = (int)$chapter['id'];
            }
        }
        return $chains;
    }

    /**
     * The chapters of these pages that are to be planned and are not.
     *
     * @param array<string,mixed> $project
     * @param int[] $pageIds
     * @return int[]
     */
    public static function unplannedChapters(array $project, array $pageIds): array
    {
        $chapterIds = array_unique(array_map(
            static fn(array $row): int => (int)$row['chapter_id'],
            self::inCourseOrder((int)$project['id'], $pageIds)
        ));
        return array_values(array_filter($chapterIds, static function (int $chapterId) use ($project): bool {
            $chapter = Chapters::require((int)$project['id'], $chapterId);
            return !ChapterPlans::has($chapter) && ChapterPlans::settings($project, $chapter)['wanted'];
        }));
    }

    /** Whether a background run has any chance of being picked up. */
    public static function cronConfigured(): bool
    {
        return trim(Config::str('app.cron_token', '')) !== '';
    }

    /**
     * How the scheduler is doing, for the UI to show.
     *
     * A background run that nobody collects is the one failure mode worth
     * warning about in advance, so the Content tab can say "the scheduler has
     * never run" before the user waits an hour for nothing.
     *
     * `now` is this server's clock, for a screen that compares it with a time
     * the server wrote down: a browser's own may be minutes away from it.
     *
     * @return array{configured:bool,last_at:int,seconds_ago:int,healthy:bool,now:int}
     */
    public static function cronStatus(): array
    {
        $last = Meta::int('cron.last_at');
        $ago = $last > 0 ? max(0, time() - $last) : 0;

        return [
            'configured' => self::cronConfigured(),
            'last_at' => $last,
            'seconds_ago' => $ago,
            // Asked to run every minute. Many hosts call every five at most, and
            // never to the second: at five minutes sharp such a scheduler was
            // absent for a moment before every call.
            'healthy' => $last > 0 && $ago < 400,
            'now' => time(),
        ];
    }

}
