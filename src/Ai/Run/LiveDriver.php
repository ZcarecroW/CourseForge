<?php
declare(strict_types=1);

namespace CourseForge\Ai\Run;

use CourseForge\Ai\PageGenerator;
use CourseForge\Ai\PageReviewer;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Runs;
use CourseForge\Support\Config;
use CourseForge\Support\Db;
use CourseForge\Support\HttpException;
use CourseForge\Support\Lock;
use CourseForge\Support\Runtime;
use Throwable;

/**
 * A run CourseForge writes itself, one page at a time, from cron.
 *
 * This is the answer to "start a five hundred page course and shut the laptop".
 * The Content tab's own generator is a loop in the browser: it is immediate and
 * it is right for a handful of pages you are watching, but it dies with the tab.
 * Here the scheduler is the loop, and the browser is only a window onto it.
 *
 * Shape of a tick
 * ---------------
 * Cron calls once a minute. Each call takes one of a small number of worker
 * slots, writes pages until it runs out of time, and lets go. Slots are leases
 * with an expiry rather than locks, because the process holding one can be
 * killed by a host time limit at any moment and a lock that had to be released
 * by hand would stop the queue for good.
 *
 * Parallelism therefore comes from cron itself: with two slots, two ticks work
 * side by side on different pages. Nothing here manages threads, and nothing
 * needs curl_multi.
 */
final class LiveDriver
{
    /**
     * How often a page is tried while its provider is too busy to answer.
     *
     * Such a failure says nothing about the page, so it is not held to
     * `app.cron_max_attempts`. With the waits of retryIn() these are a little
     * over four hours, which outlasts the outages a provider has.
     */
    public const BUSY_ATTEMPTS = 20;

    /** How many ticks may write side by side, whatever the setting says. */
    public const MAX_WORKERS = 8;

    /** Renews the slot this worker holds, while it is inside work(). */
    private static ?\Closure $keepSlot = null;

    /**
     * Works the queue until the deadline, or until there is nothing left.
     *
     * @return array{claimed:int,written:int,failed:int,slot:string}
     */
    public static function work(float $deadline): array
    {
        $written = 0;
        $failed = 0;
        $claimed = 0;

        $slots = max(1, min(self::MAX_WORKERS, Config::int('app.cron_workers', 2)));
        $lease = self::slotLease();

        // Take the first free slot. All busy means another tick is already doing
        // this work, and the right thing is to leave immediately rather than
        // queue up behind it - cron will be back in a minute.
        $slot = '';
        $owner = false;
        for ($i = 1; $i <= $slots; $i++) {
            $name = 'cron.worker.' . $i;
            $owner = Lock::acquire($name, $lease);
            if ($owner !== false) {
                $slot = $name;
                break;
            }
        }
        if ($owner === false) {
            return ['claimed' => 0, 'written' => 0, 'failed' => 0, 'slot' => ''];
        }

        self::$keepSlot = static fn(): bool => Lock::renew($slot, $lease, $owner);
        try {
            while (microtime(true) < $deadline) {
                // Batches waiting for chapter plans first: each step is short,
                // and until the last one is done nothing of the batch runs.
                if (BatchDriver::prepareNext()) {
                    if (!Lock::renew($slot, $lease, $owner)) {
                        break;
                    }
                    continue;
                }

                $item = Runs::claimNextItem();
                if ($item === null) {
                    break;
                }
                $claimed++;

                Runtime::whileWorking(self::heartbeat($item));
                try {
                    $outcome = self::writeOne($item);
                } finally {
                    Runtime::whileWorking(null);
                }
                if ($outcome === true) {
                    $written++;
                } elseif ($outcome === false) {
                    $failed++;
                }

                // Hold the slot for as long as we are actually using it.
                if (!Lock::renew($slot, $lease, $owner)) {
                    break; // somebody decided we were dead; do not fight over it
                }
            }
        } finally {
            self::$keepSlot = null;
            Lock::release($slot, $owner);
        }

        return ['claimed' => $claimed, 'written' => $written, 'failed' => $failed, 'slot' => $slot];
    }

    /**
     * How long a worker slot is held for between two renewals.
     *
     * The slot is renewed between the requests of a page and after it, never
     * during one, so the lease has to outlast the longest request rather than
     * the tick. It used to be the tick
     * plus a minute - under two minutes - while a page is allowed as long as
     * `app.ai_timeout_seconds`, half an hour by default. A page that took longer
     * than two minutes let its slot lapse while the worker was still inside the
     * provider call, the next tick took the slot, and the installation ran more
     * workers at once than `app.cron_workers` says it may - which is the one
     * number a host with a rate limit or a small CPU allowance sets on purpose.
     * A worker that dies still lets go: release() runs in a finally, and a
     * process killed outright leaves a lease that expires on its own.
     */
    private static function slotLease(): int
    {
        return max(
            Config::int('app.cron_seconds', 50),
            Config::int('app.ai_timeout_seconds', 1800),
            60,
        ) + 60;
    }

    /**
     * Writes one claimed page.
     *
     * @param array<string,mixed> $item a row from Runs::claimNextItem()
     * @return bool|null true written, false failed, null left alone because
     *         the page had been written another way since it was queued
     */
    private static function writeOne(array $item): ?bool
    {
        if ((string)($item['slot'] ?? '') === Runs::SLOT_REVIEW) {
            return self::reviewOne($item);
        }

        $runId = (int)$item['job_id'];
        $pageId = (int)$item['page_id'];
        $customId = (string)$item['custom_id'];
        $username = (string)$item['username'];
        $projectId = (int)$item['project_id'];
        $owner = (string)($item['owner'] ?? '');

        try {
            // The page is only still this run's if nobody touched it since it
            // was queued. One written by hand, or generated from the Content
            // tab, has left 'queued' - and writing it again here would throw
            // that text away and pay for the page a second time. The batch
            // path has always settled such an answer as superseded; this is
            // the same rule, asked before the money is spent rather than after.
            //
            // Asking and taking are one statement, so an edit landing in the
            // moment between a read and the provider call cannot slip past. A
            // page that no longer exists is left to the path below, which
            // reports it as the failure it is.
            if (Pages::find($projectId, $pageId) !== null && !self::takePage($projectId, $pageId)) {
                Runs::settleItem(
                    $runId,
                    $customId,
                    'superseded',
                    'The page was written another way after it was queued, so it was left as it is.',
                    Runs::ITEM_WORKING,
                    $owner,
                );
                Runs::closeIfDone($runId);
                return null;
            }

            $project = Projects::require($username, $projectId);
            if ($project['profile_id'] === null) {
                throw new \RuntimeException('This course no longer has a profile to generate with.');
            }
            $profile = Profiles::data($username, (int)$project['profile_id']);

            // PageGenerator does the whole live path: it marks the page as
            // generating, builds the prompt from the page as it stands right
            // now, sends it, and stores the answer.
            PageGenerator::run($profile, $project, $pageId, taken: true);
        } catch (Throwable $e) {
            if (PageGenerator::isSuperseded($e)) {
                Runs::settleItem($runId, $customId, 'superseded', 'Somebody wrote this page while the model was at it, so their text was kept.',
                    Runs::ITEM_WORKING, $owner);
                Runs::closeIfDone($runId);
                return null;
            }
            self::recordFailure($item, $e);
            Runs::closeIfDone($runId);
            return false;
        }

        // Settling last is deliberate: the page is written and paid for, so it
        // is kept even if the run was stopped while this page was in flight.
        // A false here only means nobody is waiting for it any more - either the
        // run ended, or the claim was taken over and somebody else has already
        // written the page.
        Runs::settleItem($runId, $customId, Runs::ITEM_DONE, '', Runs::ITEM_WORKING, $owner);
        self::clearError($runId);
        Projects::touch($projectId);
        Runs::closeIfDone($runId);

        return true;
    }

    /**
     * Says between the requests of one page that somebody is still at it: the
     * page stays this worker's, and so does its slot.
     *
     * @param array<string,mixed> $item
     */
    private static function heartbeat(array $item): \Closure
    {
        return static function () use ($item): void {
            Runs::touchItem((int)$item['job_id'], (string)$item['custom_id'], (string)($item['owner'] ?? ''));
            if (self::$keepSlot !== null) {
                (self::$keepSlot)();
            }
        };
    }

    /**
     * The seconds a provider that is too busy asked to be left alone for, 0
     * when it named none, and null for a failure that is not of that kind.
     * See HttpResult::trouble().
     *
     * A request whose answer got lost is not of that kind, however busy the
     * provider was. It may have been carried out, and it is charged for if it
     * was - so it is an attempt like any other, and not one of twenty.
     */
    public static function busyFor(Throwable $e): ?int
    {
        $wait = $e instanceof HttpException ? ($e->extra()['retry_after'] ?? null) : null;
        return is_int($wait) && !self::isLost($e) ? $wait : null;
    }

    /** Whether the request may have been carried out although no answer to it arrived. */
    private static function isLost(Throwable $e): bool
    {
        return $e instanceof HttpException && ($e->extra()['uncertain'] ?? false) === true;
    }

    /**
     * Whether trying again is pointless: CourseForge itself turned the request
     * down - no model chosen, no key, a page too large - or the answer to it
     * was an answer - cut off at the limit that is set, or refused - and the
     * same request would only buy the same one again.
     */
    public static function isFinal(Throwable $e): bool
    {
        return $e instanceof HttpException && ($e->status() === 422 || ($e->extra()['final'] ?? false) === true);
    }

    /**
     * How long to wait before the next attempt: one minute, five, then a
     * quarter of an hour each time, or longer if the provider asked for it.
     */
    public static function retryIn(int $attempt, ?int $asked): int
    {
        return max([1 => 60, 2 => 300][max(1, $attempt)] ?? 900, min(3600, $asked ?? 0));
    }

    /** Takes back what a run said about a provider that is answering again. */
    private static function clearError(int $runId): void
    {
        Db::run("UPDATE batch_jobs SET error = '' WHERE id = ? AND mode = ? AND error <> ''", [$runId, Runs::MODE_LIVE]);
    }

    /**
     * Checks one page of a review run.
     *
     * The page is written and stays as it is whatever happens here, so unlike
     * a page being written its status is never touched: a check that fails is
     * an item that failed, not a page that did.
     *
     * @param array<string,mixed> $item
     */
    private static function reviewOne(array $item): bool
    {
        $runId = (int)$item['job_id'];
        $customId = (string)$item['custom_id'];
        $owner = (string)($item['owner'] ?? '');
        try {
            $project = Projects::require((string)$item['username'], (int)$item['project_id']);
            $profile = Profiles::data((string)$item['username'], (int)$project['profile_id']);
            $wanted = PageReviewer::wanted($project, Pages::require((int)$item['project_id'], (int)$item['page_id']));
            if ($wanted['facts'] || $wanted['overlaps']) {
                PageReviewer::run($profile, $project, (int)$item['page_id'], $wanted['facts'], $wanted['overlaps']);
            }
            Runs::settleItem($runId, $customId, Runs::ITEM_DONE, '', Runs::ITEM_WORKING, $owner);
            self::clearError($runId);
        } catch (Throwable $e) {
            if (!self::mayTryAgain($item, $e) || !self::tryLater($item, $e)) {
                Runs::settleItem($runId, $customId, 'errored', $e->getMessage(), Runs::ITEM_WORKING, $owner);
            }
            Runs::closeIfDone($runId);
            return false;
        }
        Runs::closeIfDone($runId);
        return true;
    }

    /**
     * Decides whether a failure is worth another go.
     *
     * Most failures on this path are transient - a rate limit, a gateway hiccup,
     * a provider having a bad minute - and the queue is long enough that coming
     * back to the page later costs nothing. Later is a time written on the page
     * (see retryIn()), not the next turn of the loop. A page that has failed
     * repeatedly is a real problem and is left alone with its error showing;
     * a provider that is too busy is not the page's failure, and is given more
     * patience (see tryLater()).
     *
     * Every write here is conditional on the claim still being this worker's,
     * because by the time a failure is reported the claim may be somebody's
     * else: this process can have spent an hour inside a provider call that the
     * scheduler long ago decided was dead. A settle that is refused means
     * another attempt owns the page now, and the right thing is to say nothing
     * at all about it.
     *
     * @param array<string,mixed> $item a row from Runs::claimNextItem()
     */
    private static function recordFailure(array $item, Throwable $e): void
    {
        $runId = (int)$item['job_id'];
        $customId = (string)$item['custom_id'];
        $projectId = (int)$item['project_id'];
        $pageId = (int)$item['page_id'];
        $owner = (string)($item['owner'] ?? '');
        $message = $e->getMessage();

        if (self::mayTryAgain($item, $e)) {
            if (self::tryLater($item, $e)) {
                // PageGenerator::run has already stamped the page as failed;
                // put it back in the queue so the tab shows it as waiting.
                self::requeuePage($pageId);
                return;
            }
            // No queue left to go back into. Either somebody else holds the
            // claim now, in which case the release below is refused too and
            // nothing happens, or the run was stopped while this page was in
            // flight - and then the item has to be ended rather than left
            // holding a page against a run that will never ask for it again.
            self::releaseFromStoppedRun($runId, $customId, $projectId, $pageId, Runs::ITEM_WORKING, $owner);
            return;
        }

        // Failing the page is inside the guard, not beside it. A worker whose
        // settle was refused no longer speaks for this page, and stamping an
        // error on one another worker is writing shows it as failed in the
        // Content tab while the run panel reports it written.
        if (Runs::settleItem($runId, $customId, 'errored', $message, Runs::ITEM_WORKING, $owner)) {
            PageGenerator::fail($pageId, $message);
            if ($e instanceof HttpException && ($e->extra()['plan'] ?? false) === true) {
                self::failChapter($item, $message);
            }
        }
    }

    /**
     * Ends the pages still waiting behind one whose chapter could not be
     * planned. Each of them would have asked for the same plan as often as
     * this one did, and paid for every one of those requests.
     *
     * @param array<string,mixed> $item
     */
    private static function failChapter(array $item, string $why): void
    {
        $chapter = (int)(Pages::find((int)$item['project_id'], (int)$item['page_id'])['chapter_id'] ?? 0);
        foreach (Runs::pendingItems((int)$item['job_id']) as $other) {
            if ((string)$other['status'] !== Runs::ITEM_PENDING
                || (int)(Pages::find((int)$item['project_id'], (int)$other['page_id'])['chapter_id'] ?? 0) !== $chapter) {
                continue;
            }
            if (Runs::settleItem((int)$item['job_id'], (string)$other['custom_id'], 'errored', $why, Runs::ITEM_PENDING)) {
                PageGenerator::fail((int)$other['page_id'], $why);
            }
        }
    }

    /**
     * Whether a page has a turn left after this failure: the attempts in the
     * settings for what went wrong with it, and rather more patience with a
     * provider that had no time. The two are counted apart, so that an evening
     * of rate limits does not leave a page one mishap away from being given up.
     *
     * @param array<string,mixed> $item
     */
    private static function mayTryAgain(array $item, Throwable $e): bool
    {
        if (self::isFinal($e)) {
            return false;
        }
        return self::busyFor($e) !== null
            ? (int)($item['waits'] ?? 0) < self::BUSY_ATTEMPTS
            : (int)$item['attempts'] < max(1, Config::int('app.cron_max_attempts', 3));
    }

    /**
     * Puts a claimed page back into the queue with the time it may be tried
     * again. False when it is not this worker's any more.
     *
     * A provider that is too busy is too busy for the other pages of the run
     * as well. They are held back until it is worth asking again, so that one
     * page a minute finds out rather than all of them, and the run says what
     * it is waiting for. The same goes for answers that got lost, where each
     * page that finds out may be paid for. Other runs, which may go through
     * another provider or another account, are not touched.
     *
     * @param array<string,mixed> $item
     */
    private static function tryLater(array $item, Throwable $e): bool
    {
        $runId = (int)$item['job_id'];
        $busy = self::busyFor($e);
        $turn = $busy !== null ? (int)($item['waits'] ?? 0) + 1 : (int)$item['attempts'];
        $requeued = Runs::requeueItem(
            $runId, (string)$item['custom_id'], $e->getMessage(), (string)($item['owner'] ?? ''), self::retryIn($turn, $busy), $busy !== null,
        );
        if ($requeued && ($busy !== null || self::isLost($e))) {
            Runs::pause($runId, max(60, min(900, $busy ?? 0)));
            Runs::update($runId, ['error' => mb_substr('Waiting for the provider and trying again by itself. ' . $e->getMessage(), 0, 500)]);
        }
        return $requeued;
    }

    /**
     * Gives back pages nothing is working on any more, and closes runs that are
     * finished but were never noticed.
     *
     * Three kinds of page end up here: one whose worker never came back, one
     * whose run was stopped while it was in flight, and one queued against a run
     * that has already ended. The last is the only one that cannot fix itself -
     * nothing claims it and the unique index goes on holding its page - so it is
     * swept up whether or not anything is left to retry.
     *
     * Putting the page itself right is half the job, not an afterthought.
     * Releasing the item and leaving the page saying "queued" with nothing
     * queued for it is exactly the sort of thing that is never noticed until
     * somebody wonders why one page of five hundred never arrived.
     *
     * @return int items released
     */
    public static function recover(): int
    {
        $maxAttempts = max(1, Config::int('app.cron_max_attempts', 3));
        $released = 0;

        // Never less than one request may take: the worker says it is there
        // after each of them and cannot during one, and a page handed on
        // while it is being written is paid for twice.
        $stale = max(120, Config::int('app.cron_item_timeout_seconds', 1800), Config::int('app.ai_timeout_seconds', 1800) + 60);
        foreach (Runs::staleItems($stale) as $item) {
            $runId = (int)$item['job_id'];
            $pageId = (int)$item['page_id'];
            $customId = (string)$item['custom_id'];
            $projectId = (int)$item['project_id'];
            // The claim as it stood when the row was read. Handing it back is a
            // compare-and-set on that token, so a worker that turns out to have
            // been alive after all and settles in the moment between the two
            // statements keeps the answer it paid for.
            $owner = (string)($item['owner'] ?? '');

            // The page itself was written and stored, and what was cut short is
            // the check after it. Handing it back would write it again from
            // nothing and pay for it a second time.
            if ((string)($item['slot'] ?? '') !== Runs::SLOT_REVIEW
                && (string)(Pages::find($projectId, $pageId)['status'] ?? '') === 'generated') {
                if (Runs::settleItem($runId, $customId, Runs::ITEM_DONE, '', Runs::ITEM_WORKING, $owner)) {
                    $released++;
                }
                continue;
            }

            if ((int)$item['attempts'] < $maxAttempts) {
                if (Runs::requeueItem($runId, $customId, '', $owner)) {
                    if ((string)($item['slot'] ?? '') !== Runs::SLOT_REVIEW) {
                        self::requeuePage($pageId);
                    }
                    $released++;
                } elseif (self::releaseFromStoppedRun($runId, $customId, $projectId, $pageId, Runs::ITEM_WORKING, $owner)) {
                    // The run was stopped while this page was in flight and its
                    // worker never came back to notice.
                    $released++;
                }
                continue;
            }

            $why = 'Generation was interrupted repeatedly and was given up on.';
            if (Runs::settleItem($runId, $customId, 'errored', $why, Runs::ITEM_WORKING, $owner)
                && (string)($item['slot'] ?? '') !== Runs::SLOT_REVIEW) {
                PageGenerator::fail($pageId, $why);
            }
        }

        // Pages queued against a run that has already ended. Nothing claims
        // these and the unique index goes on holding them, so they are swept up
        // here - both any an earlier release stranded and any some path nobody
        // has thought of makes later.
        foreach (Runs::strandedItems() as $item) {
            if (self::releaseFromStoppedRun(
                (int)$item['job_id'],
                (string)$item['custom_id'],
                (int)$item['project_id'],
                (int)$item['page_id'],
                Runs::ITEM_PENDING,
            )) {
                $released++;
            }
        }

        foreach (Runs::open('', Runs::MODE_LIVE) as $run) {
            Runs::closeIfDone((int)$run['id']);
        }
        return $released;
    }

    /**
     * Ends an item belonging to a run that has already stopped, and gives its
     * page back.
     *
     * Cancelling releases every page the run holds, but the one page it cannot
     * release is the one being written at that moment - the worker has to be
     * allowed to finish and keep what has been paid for. This is where that page
     * is let go afterwards, whichever way the attempt ended.
     */
    private static function releaseFromStoppedRun(
        int $runId,
        string $customId,
        int $projectId,
        int $pageId,
        string $from,
        string $owner = '',
    ): bool {
        $why = $from === Runs::ITEM_WORKING
            ? 'The run was stopped while this page was being written.'
            : 'The run was stopped before this page was written.';

        if (!Runs::settleItem($runId, $customId, 'canceled', $why, $from, $owner)) {
            return false;
        }

        // 'queued' and 'generating' both mean a run has this page in hand, and
        // both become lies the moment the run ends - a page left saying either,
        // with nothing working on it, is the symptom nobody ever traces back to
        // here. Anything else is left as it is: an attempt that failed keeps its
        // error, and a page written another way keeps what it says.
        Pages::release($pageId);
        return true;
    }

    /**
     * Moves a page from 'queued' to 'generating', and says whether it was
     * still queued to move.
     */
    private static function takePage(int $projectId, int $pageId): bool
    {
        return Db::run(
            "UPDATE pages SET status = 'generating', error = '', updated_at = ?
              WHERE id = ? AND project_id = ? AND status = 'queued'",
            [time(), $pageId, $projectId]
        )->rowCount() > 0;
    }

    /**
     * Puts a page back into the queue as a failed attempt left it. One a
     * person has written since is not waiting for anything: its turn comes, is
     * found to have been taken, and costs nothing.
     */
    private static function requeuePage(int $pageId): void
    {
        Pages::updateWhile($pageId, ['error', 'generating', 'queued'], ['status' => 'queued', 'error' => '']);
    }
}
