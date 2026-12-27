<?php
declare(strict_types=1);

namespace CourseForge\Ai\Run;

use CourseForge\Ai\Batch\BatchHandle;
use CourseForge\Ai\Batch\BatchItemRequest;
use CourseForge\Ai\Batch\BatchItemResult;
use CourseForge\Ai\Batch\BatchStatus;
use CourseForge\Ai\ChapterPlanner;
use CourseForge\Ai\Completion;
use CourseForge\Ai\PageGenerator;
use CourseForge\Ai\Provider\BatchCapable;
use CourseForge\Ai\Provider\Providers;
use CourseForge\Ai\Usage;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Runs;
use CourseForge\Domain\UsageLog;
use CourseForge\Support\Config;
use CourseForge\Support\Db;
use CourseForge\Support\HttpException;
use CourseForge\Support\Lock;
use CourseForge\Support\Runtime;
use RuntimeException;
use Throwable;

/**
 * A run served by the provider's own batch queue.
 *
 * Every prompt is built up front and handed over in one submission; the answers
 * come back within a day, at half the price. Nothing here holds state between
 * calls: submitting writes the remote id, polling reads it back, and either can
 * happen in a browser request or in a cron tick without knowing which did it
 * last.
 *
 * That is why the provider is handed a BatchHandle rather than an id. The
 * reference a batch's results are downloaded by is not always known when the
 * batch is created - on OpenAI it is a pair of file ids that only exist once
 * processing finishes - so a poll can come back with something new to remember,
 * and the run row is where it is remembered.
 *
 * The handle also carries the two dates a queued course can be lost on, and
 * they are the reason this class watches a clock at all. The provider stops
 * running a batch after its window - a day, two on Gemini - and stops serving
 * the finished answers after its retention period, which is a month or more and
 * a different number on every provider. Both are recorded at submission and
 * both are read on every poll, because a run that quietly passes either one is
 * a course that has to be written and paid for a second time.
 */
final class BatchDriver
{
    /**
     * How long past its stated deadline a batch is still given the benefit of
     * the doubt.
     *
     * A queue that is assembling results as the window closes goes on
     * reporting the batch as running for a few minutes afterwards, and the two
     * clocks involved are not the same clock. Calling that dead on the second
     * would write off answers that were about to arrive.
     */
    private const EXPIRY_GRACE_SECONDS = 900;

    /** How long a batch being prepared is held between two renewals; see Runtime::keepAlive(). */
    private const PREPARE_SECONDS = 180;

    /**
     * How long past its deadline a batch with no known download deadline is
     * waited for before it is written off.
     *
     * Every other run waits for the provider to report an end, however late,
     * because its download deadline is what bounds the wait. A run without one
     * has nothing to bound it, and a provider that never stops calling a batch
     * running would otherwise keep it open for ever. Two days past a one-day
     * window is far beyond any queue still assembling results.
     */
    private const OVERDUE_BACKSTOP_SECONDS = 2 * 86400;

    /**
     * Builds every prompt and hands the lot to the provider.
     *
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $project
     * @param array<int,int> $pageIds
     */
    public static function submit(
        int $runId,
        BatchCapable $provider,
        array $profile,
        array $project,
        array $pageIds,
        string $model,
    ): void {
        $items = [];
        // The research decision has to travel into the queue too - and so does
        // the answer to whether the queue can search. A page told to look
        // things up by a queue that has no search comes back tomorrow with
        // sources nobody read.
        $canSearch = Completion::searches($profile, 'page', true);
        // The shared part is one text, built anew for every page. Held once, a
        // course of hundreds of pages fits into memory; held for each of them
        // it did not, and the process died with the run half begun.
        $seen = [];
        $once = static function (string $text) use (&$seen): string {
            return $seen[$text] ??= $text;
        };
        foreach ($pageIds as $pageId) {
            $plan = PageGenerator::plan($profile, $project, $pageId, queued: true, canSearch: $canSearch);
            $request = Completion::request(
                $profile,
                'page',
                $once($plan['system']),
                $plan['user'],
                $plan['research'],
                $plan['max_searches'],
                array_map($once, $plan['context']),
                $plan['earlier'],
                $plan['effort'],
            );
            $items[] = new BatchItemRequest(RunManager::customId($pageId), $request->withModel($model));
        }

        try {
            $handle = $provider->submitBatch($items);
        } catch (HttpException $e) {
            // Sent, and no answer came back: the provider may be running it.
            throw self::isUncertain($e)
                ? new HttpException(
                    $e->getMessage() . ' The provider may have the batch all the same, so look at its console before '
                        . 'you send these pages again.',
                    $e->status(),
                    $e->extra(),
                )
                : $e;
        }
        try {
            $recorded = Runs::activate(
                $runId,
                $handle->remoteId,
                $handle->remoteState,
                $handle->refJson(),
                $handle->expiresAt ?? 0,
                $handle->resultsExpireAt ?? 0,
            );
            if (!$recorded) {
                throw new RuntimeException('the run was stopped while the batch was on its way');
            }
            if (is_string($handle->ref['note'] ?? null)) {
                Runs::update($runId, ['error' => mb_substr($handle->ref['note'], 0, 500)]);
            }
        } catch (Throwable $e) {
            // The provider has the batch and the database does not. The
            // caller is about to discard the reservation, which is right for a
            // submission that never left - and would here leave a batch
            // running and billing under an id nothing records, while the
            // person retries and submits a second one. So the batch is taken
            // back where that is possible before the failure is reported, and
            // the report names the id where it is not.
            $withdrawn = false;
            if ($provider->canCancel()) {
                try {
                    $withdrawn = $provider->cancelBatch($handle);
                } catch (Throwable $cancelFailure) {
                    Runtime::log('batch.withdraw', $cancelFailure);
                }
            }
            throw new RuntimeException(
                'The provider accepted the batch but CourseForge could not record it (' . $e->getMessage() . '). '
                . ($withdrawn
                    ? 'The batch was cancelled at the provider; nothing has been charged for what did not run.'
                    : 'The batch is still running there as ' . $handle->remoteId . ' and is not tracked here - '
                        . 'cancel it from the provider\'s console before queueing these pages again.'),
                0,
                $e
            );
        }
    }

    /**
     * Asks the provider where the run stands and writes home anything finished.
     *
     * Safe to call as often as you like: a run that has already ended returns
     * its stored state without a network call, and results are applied under a
     * per-page guard so two pollers cannot write the same page twice.
     *
     * Two deadlines end a poll before the provider is asked anything, and they
     * are the reason the handle carries both. Past the download deadline the
     * answers have been deleted, so there is nothing to ask about and the run
     * is closed rather than retried once a minute for ever. Past the batch's
     * own window the queue will not run what is left, whatever it says - and
     * that one is not a write-off, because the pages it did answer are still
     * there to collect once the provider reports the batch ended.
     *
     * @return array<string,mixed>
     */
    public static function poll(string $username, int $runId): array
    {
        $run = Runs::require($username, $runId);
        if (Runs::isTerminal((string)$run['status'])) {
            return Runs::summary($run);
        }
        if ((string)$run['remote_id'] === '') {
            // On its way to the provider - or left behind by a request that
            // died while it was sending. Nothing would ever take the pages back.
            if ((Runs::options($run)['prepare'] ?? false) !== true
                && (int)$run['created_at'] < time() - 2 * max(1800, Config::int('app.ai_timeout_seconds', 1800))) {
                self::giveUp($run, 'The request that was sending this batch was cut short, so CourseForge does not know whether '
                    . 'the provider has it. Look at its console before you start these pages again.');
            }
            return Runs::summary(Runs::require($username, $runId));
        }

        $handle = self::handle($run);
        if ($handle->unreachable()) {
            self::abandon($runId, self::deletedMessage($handle));
            return Runs::summary(Runs::require($username, $runId));
        }

        // Written down before anything is asked. A poll that takes the whole
        // process with it - out of memory, out of time - would otherwise be the
        // first thing the next tick does again, and the one after that.
        $failures = (int)($run['poll_failures'] ?? 0);
        Runs::update($runId, ['polled_at' => time(), 'poll_failures' => $failures + 1]);

        try {
            $provider = self::providerFor($username, $run);
        } catch (Throwable $e) {
            // The profile or the account inside it is gone, or cannot be read.
            // The batch is not: it runs on at the provider, and its answers are
            // there to collect once the account is back. Stopping the run is
            // what gives it up, and that is for a person to decide.
            Runs::update($runId, ['error' => mb_substr($e->getMessage() . ' The batch is still at the provider: put the '
                . 'AI account back into the profile to collect it, or stop the run to give it up.', 0, 500)]);
            return Runs::summary(Runs::require($username, $runId));
        }

        try {
            $status = $provider->pollBatch($handle);
        } catch (Throwable $e) {
            Runs::update($runId, ['error' => mb_substr('The provider could not be asked about this batch. ' . $e->getMessage(), 0, 500)]);
            throw $e;
        }

        // Whatever the poll learned goes back into the handle before anything
        // else touches it: on OpenAI this is the only call that ever reports
        // the result file ids, and a poll that discovers them and does not
        // write them down has to be made all over again to read the results.
        $handle->mergeRef($status->ref);

        // A window that has closed does not reopen, and not every provider says
        // so promptly - a batch can go on being reported as running well past
        // the deadline it was given. That is worth saying on the run, and it
        // is not worth acting on. This used to be read as expired on the spot
        // and settled: but a batch the provider still calls running has no
        // results to hand over yet - OpenAI writes its output file, and
        // Anthropic and OpenRouter their results, only once the batch has
        // ended - so the download came back empty, every page still waiting
        // was written off as unanswered, the run was closed, and the answers
        // the provider delivered a few minutes later were never collected.
        //
        // So the run stays open with the reason recorded, and is settled when
        // the provider itself reports an end. Polling it meanwhile costs one
        // request a minute; the download deadline is what finally stops that,
        // because past it the run is abandoned above. Only a run with no
        // download deadline on record - one stored before the column existed,
        // or a gateway that never said - is still read as expired, and only
        // after a backstop long enough that no queue is plausibly finishing.
        if (!$status->finished() && $handle->dead(time() - self::EXPIRY_GRACE_SECONDS)) {
            $status = $handle->resultsExpireAt === null && $handle->dead(time() - self::OVERDUE_BACKSTOP_SECONDS)
                ? self::expired($status, $handle)
                : self::overdue($status, $handle);
        }

        Runs::update($runId, [
            'remote_state' => (string)$status->rawState,
            'counts' => json_encode($status->counts, JSON_UNESCAPED_SLASHES) ?: '{}',
            'polled_at' => time(),
            'poll_failures' => 0,
            'error' => $status->error,
        ] + ($status->ref !== [] ? ['remote_ref' => $handle->refJson()] : [])
          + (!$status->finished() ? ['status' => Runs::RUNNING] : []));

        if (!$status->finished()) {
            return Runs::summary(Runs::require($username, $runId));
        }

        self::settle($username, $run, $provider, $handle, $status);
        Projects::touch((int)$run['project_id']);

        return Runs::summary(Runs::require($username, $runId));
    }

    /**
     * Asks the provider to stop, then settles whatever it managed to finish.
     *
     * A cancel is asynchronous everywhere, and every provider answers "already
     * ended" with the same status code as "no such batch" - so the first thing
     * this does is look. A run that finished while the user was reaching for
     * the button is collected, not thrown away.
     *
     * @return array<string,mixed>
     */
    public static function cancel(string $username, int $runId): array
    {
        $run = Runs::require($username, $runId);
        if ((string)$run['remote_id'] === '') {
            // On its way to the provider this very moment. Dropping the run now
            // would leave a batch nobody collects; in a minute it can be
            // stopped like any other.
            if ((Runs::options($run)['sending'] ?? false) === true) {
                return Runs::summary($run) + [
                    'canceled' => false,
                    'message' => 'This batch is being sent to the provider right now. Stop it again in a minute.',
                ];
            }
            $summary = Runs::summary($run);
            foreach (Runs::pendingItems($runId) as $item) {
                self::release((int)$run['project_id'], (int)$item['page_id']);
            }
            Runs::discard($runId);
            return ['terminal' => true, 'status' => Runs::CANCELED] + $summary;
        }

        try {
            $provider = self::providerFor($username, $run);
        } catch (Throwable $e) {
            // Nobody left to ask, and somebody who wants it closed.
            self::abandon($runId, 'Stopped. ' . $e->getMessage() . ' The batch could not be cancelled and may still be running at the provider.');
            return Runs::summary(Runs::require($username, $runId)) + ['canceled' => false, 'message' => 'The run is closed here. '
                . 'The batch could not be cancelled, because the AI account it was sent with is gone.'];
        }

        try {
            $handle = self::handle($run);
            $status = $provider->pollBatch($handle);
            $handle->mergeRef($status->ref);

            if ($status->finished()) {
                // Too late to cancel, and that is good news: collect it instead.
                self::settle($username, $run, $provider, $handle, $status, stopping: true);
                Projects::touch((int)$run['project_id']);
                return Runs::summary(Runs::require($username, $runId));
            }

            // Asked once. A second press while the provider is still winding
            // the batch down has nothing to add, and on some gateways a cancel
            // of a batch already cancelling is an error.
            if ($status->state === BatchStatus::CANCELLING) {
                return Runs::summary(Runs::require($username, $runId)) + [
                    'canceled' => false,
                    'message' => 'The provider is already stopping this batch. The pages it had finished arrive '
                        . 'with the next check, and the rest are released then.',
                ];
            }

            // A provider with no cancel route is not asked. OpenRouter's is
            // undocumented, and a button that answers 404 is worse than one
            // that is not offered. The run is left open all the same: the
            // batch runs on at the provider whatever is done here, and closing
            // the run would only mean nobody collects what it produces.
            if (!$provider->canCancel()) {
                $why = $provider->label() . ' has no way to stop a batch once it is queued. The run stays open '
                    . 'and its pages arrive as the provider finishes them; a page you write another way in the '
                    . 'meantime keeps your version.';
                Runs::update($runId, ['error' => mb_substr($why, 0, 500)]);
                Projects::touch((int)$run['project_id']);

                return Runs::summary(Runs::require($username, $runId)) + ['canceled' => false, 'message' => $why];
            }

            if (!$provider->cancelBatch($handle)) {
                $why = $provider->label() . ' refused to stop this batch. It runs on there and the run stays open, '
                    . 'so that its pages are collected when it is done.';
                Runs::update($runId, ['error' => mb_substr($why, 0, 500)]);
                Projects::touch((int)$run['project_id']);

                return Runs::summary(Runs::require($username, $runId)) + ['canceled' => false, 'message' => $why];
            }
        } catch (Throwable $e) {
            // Nothing below this point is reversible: it settles every pending
            // item as canceled and closes the run for good. Doing that after a
            // failure to *reach* the provider would be closing a batch that is
            // very likely still running - and still being billed - on the
            // strength of a DNS blip. The run is then terminal here and alive
            // there, with no way left to collect the pages it produces.
            //
            // So a failure to reach the provider leaves the run open, exactly
            // as poll() does. The error is recorded, the person sees why, and
            // pressing Cancel again once the network is back does the real
            // thing. This is the same rule settle() states for downloading
            // results: an error talking to a provider is never evidence about
            // what the provider did.
            Runs::update($runId, ['error' => mb_substr($e->getMessage(), 0, 500)]);
            Projects::touch((int)$run['project_id']);

            return Runs::summary(Runs::require($username, $runId)) + [
                'canceled' => false,
                'error' => 'The provider could not be reached, so the batch was left as it is rather than '
                    . 'closed here while it may still be running there. Try again in a moment.',
            ];
        }

        // Requested, not done. A cancel is asynchronous on every provider and
        // the batch keeps whatever it had already answered - pages that were
        // paid for - which nothing can download while the batch is still
        // winding down. This used to settle every pending item as canceled
        // and close the run on the spot, so those answers were never fetched
        // and the pages went back to pending as if nothing had been written.
        // The run stays open instead: the next poll finds the batch cancelled,
        // collects the finished pages, and releases only the rest.
        $message = 'Stopping. The pages the provider had already written arrive with the next check, '
            . 'and the rest are released then.';
        Runs::update($runId, [
            'status' => Runs::RUNNING,
            'error' => $message,
            'polled_at' => time(),
        ] + ($status->ref !== [] ? ['remote_ref' => $handle->refJson()] : []));
        Projects::touch((int)$run['project_id']);

        return Runs::summary(Runs::require($username, $runId)) + ['canceled' => true, 'message' => $message];
    }

    /* ------------------------------------------------------------ internals */

    /**
     * Turns a finished batch into pages, and only then closes the run.
     *
     * The order matters. Downloading the results can fail on its own - a
     * timeout, a rate limit, a connection that dies half way through a large
     * JSONL file - and the one thing that must never happen is treating that as
     * "the provider had no answer for these pages". So a failed fetch leaves the
     * run open to be tried again, and pages are only written off as unanswered
     * once a download has actually succeeded.
     *
     * The download and the applying happen inside the same try because the
     * results are a stream: a provider that reads a large results file line by
     * line raises its connection errors while the lines are being consumed, not
     * when the call is made. Pages already written before that point stay
     * written - settling one is guarded - and the rest are collected on the
     * next poll.
     *
     * A download that worked and held nothing is not an answer either. A batch
     * the provider calls done has at least one line in it, if only to say what
     * went wrong; none at all is a provider that has not finished writing its
     * results, or a page that is not the results. Read as "no answers", it
     * wrote off every page of a batch that had been paid for, and closed the
     * run so that nobody would ask again.
     *
     * @param array<string,mixed> $run
     * @param bool $stopping somebody wants the run closed, whatever there is to collect
     */
    private static function settle(
        string $username,
        array $run,
        BatchCapable $provider,
        BatchHandle $handle,
        BatchStatus $status,
        bool $stopping = false,
    ): void {
        $runId = (int)$run['id'];

        if ($status->hasResults()) {
            try {
                $lines = self::apply($username, $run, $provider->fetchBatchResults($handle));
                if ($lines === 0 && !$stopping && $status->state === BatchStatus::DONE && Runs::pendingItems($runId) !== []) {
                    Runs::update($runId, [
                        'error' => 'The provider says this batch is done, but has handed over no answers yet. They are asked '
                            . 'for again. If that goes on, look at the batch in the provider\'s console, or stop the run to '
                            . 'give it up.',
                        'polled_at' => time(),
                        'poll_failures' => (int)($run['poll_failures'] ?? 0) + 1,
                    ]);
                    return;
                }
            } catch (Throwable $e) {
                Runs::update($runId, [
                    'error' => 'The results could not be downloaded: ' . mb_substr($e->getMessage(), 0, 400),
                    'polled_at' => time(),
                    'poll_failures' => (int)($run['poll_failures'] ?? 0) + 1,
                ]);
                return; // stays open; the next poll tries again
            }

            // What the download had no answer for. After a cancel that is the
            // work the provider never started, and those pages go back to
            // pending rather than into an error state: nothing went wrong with
            // them, somebody pressed Stop. Anything else is a page the batch
            // should have answered and did not.
            $stopped = $status->state === BatchStatus::CANCELLED;
            foreach (Runs::pendingItems($runId) as $item) {
                if ($stopped) {
                    if (Runs::settleItem($runId, (string)$item['custom_id'], 'canceled', 'Stopped before the provider answered.')) {
                        self::release((int)$run['project_id'], (int)$item['page_id']);
                    }
                } elseif (Runs::settleItem($runId, (string)$item['custom_id'], 'errored', 'The provider returned no result for this page.')) {
                    PageGenerator::fail((int)$item['page_id'], 'The batch finished without an answer for this page.');
                }
            }

            try {
                // The answers are on this side now, so whatever the provider is
                // still holding for us can go. An OpenAI batch input file counts
                // against the organisation's storage until it is deleted.
                $provider->releaseBatch($handle);
            } catch (Throwable $e) {
                // Housekeeping only. A course that was written and stored is not
                // a failed run because a cleanup call came back badly.
                Runtime::log('batch.release', $e);
            }
        } else {
            $why = $status->error !== '' ? $status->error : 'The batch failed before it ran.';
            foreach (Runs::pendingItems($runId) as $item) {
                if (Runs::settleItem($runId, (string)$item['custom_id'], 'errored', $why)) {
                    PageGenerator::fail((int)$item['page_id'], $why);
                }
            }
            try {
                $provider->releaseBatch($handle); // a file that was refused is left behind like one that was read
            } catch (Throwable $e) {
                Runtime::log('batch.release', $e);
            }
        }

        Runs::update($runId, [
            'status' => match ($status->state) {
                BatchStatus::FAILED => Runs::FAILED,
                BatchStatus::CANCELLED => Runs::CANCELED,
                default => Runs::COMPLETED,
            },
            'finished_at' => time(),
        ]);
    }

    /**
     * Writes the answers home.
     *
     * The outstanding pages are indexed up front and the answers are walked
     * past them, rather than the other way round, because the results are an
     * iterable that may only be traversed once - a 200 MB JSONL download is
     * read a line at a time and never exists as an array. Anything the stream
     * has no answer for is left pending for the caller to write off.
     *
     * @param array<string,mixed> $run
     * @param iterable<string,BatchItemResult> $results
     * @return int how many lines there were, whoever they belonged to
     */
    private static function apply(string $username, array $run, iterable $results): int
    {
        $runId = (int)$run['id'];
        $projectId = (int)$run['project_id'];
        $project = Projects::require($username, $projectId);

        $outstanding = [];
        foreach (Runs::pendingItems($runId) as $item) {
            $outstanding[(string)$item['custom_id']] = (int)$item['page_id'];
        }

        $written = [];
        try {
            return self::applyAll($run, $project, $results, $outstanding, $written);
        } finally {
            // A batch cannot check its own pages: its answers arrive together,
            // and the check is a request of its own. The worker does it
            // afterwards - for the pages that arrived before a download broke
            // off as well, because the next poll does not see them again.
            if ($written !== []) {
                try {
                    RunManager::startReview($username, $project, $written);
                } catch (Throwable $e) {
                    Runtime::log('batch.review', $e);
                }
            }
        }
    }

    /**
     * @param array<string,mixed> $run
     * @param array<string,mixed> $project
     * @param iterable<string,BatchItemResult> $results
     * @param array<string,int> $outstanding custom id => page id
     * @param int[] $written the pages stored so far
     */
    private static function applyAll(array $run, array $project, iterable $results, array $outstanding, array &$written): int
    {
        $runId = (int)$run['id'];
        $projectId = (int)$run['project_id'];
        $lines = 0;

        foreach ($results as $result) {
            $lines++;
            $customId = $result->customId;
            if (!isset($outstanding[$customId])) {
                continue; // not ours, or settled by somebody who polled first
            }
            $pageId = $outstanding[$customId];
            unset($outstanding[$customId]);

            // Filed whatever the answer is worth - a page that was refused or
            // cut off has been billed like any other - and only by whoever
            // settles it, or two polls at once file every page twice.
            $bill = static function () use ($result, $run, $projectId, $pageId): void {
                if ($result->usage !== null) {
                    UsageLog::record(
                        ['project_id' => $projectId, 'page_id' => $pageId, 'kind' => 'page'],
                        (string)$run['model'],
                        Usage::read($result->usage),
                        true,
                    );
                }
            };

            if (!$result->succeeded()) {
                $why = $result->errorMessage();
                if ($why === '' && $result->status !== BatchItemResult::CANCELLED) {
                    $why = 'The batch returned no content.';
                }
                // A line the provider called a success with nothing in it - a
                // refusal, an answer cut off at the output cap - is a failure
                // here, and is settled as one. Settling it under the provider's
                // own word counted the page as written in the run panel while
                // the page itself showed the error below.
                $status = $result->status === BatchItemResult::SUCCEEDED ? 'errored' : $result->status;
                if (!Runs::settleItem($runId, $customId, $status, $why)) {
                    continue;
                }
                $bill();
                // A line the provider marked cancelled is a page that was
                // stopped, not one that failed: Anthropic reports the requests
                // a cancel cut short inside an otherwise ended batch.
                if ($result->status === BatchItemResult::CANCELLED) {
                    self::release($projectId, $pageId);
                } else {
                    PageGenerator::fail($pageId, $why);
                }
                continue;
            }

            $page = Pages::find($projectId, $pageId);
            if ($page === null) {
                if (Runs::settleItem($runId, $customId, 'errored', 'The page no longer exists.')) {
                    $bill();
                }
                continue;
            }

            // The page is only still ours if nobody touched it while the batch
            // ran. A page rewritten by hand, or generated live, has left
            // 'queued' - and a day-old answer must not overwrite that. One that
            // holds no text was not written by anybody, whatever its status
            // says: a live attempt that failed is no reason to throw away an
            // answer that has been paid for.
            $elsewhere = (string)$page['status'] === 'generating'
                || ((string)$page['status'] === 'generated' && trim((string)$page['content']) !== '');
            if ($elsewhere) {
                if (Runs::settleItem(
                    $runId,
                    $customId,
                    'superseded',
                    'The page was written another way while the batch was queued, so this answer was discarded.'
                )) {
                    $bill();
                }
                continue;
            }

            try {
                $mine = Db::transaction(static function () use ($runId, $customId, $project, $page, $result): bool {
                    if (!Runs::settleItem($runId, $customId, Runs::ITEM_DONE)) {
                        return false;
                    }
                    PageGenerator::store($project, $page, $result->content(), (string)$page['content']);
                    return true;
                });
                if ($mine) {
                    $bill();
                    $written[] = $pageId;
                }
            } catch (Throwable $e) {
                if (Runs::settleItem($runId, $customId, PageGenerator::isSuperseded($e) ? 'superseded' : 'errored', $e->getMessage())) {
                    $bill();
                    PageGenerator::fail($pageId, $e->getMessage());
                }
            }
        }
        return $lines;
    }

    /** Whether a failed request may have been carried out. See HttpResult::trouble(). */
    private static function isUncertain(Throwable $e): bool
    {
        return $e instanceof HttpException && ($e->extra()['uncertain'] ?? false) === true;
    }

    /**
     * Takes one step towards sending a batch that waits for chapter plans:
     * plans one chapter, or sends the batch once they are all there.
     *
     * One step per call, because the worker renews its slot between them and
     * a course has more chapters than a tick has minutes.
     *
     * @return bool whether anything was done
     */
    public static function prepareNext(): bool
    {
        foreach (Runs::preparing() as $run) {
            if ((int)(Runs::options($run)['retry_at'] ?? 0) > time()) {
                continue; // the last step failed, and it is too early for another
            }
            $runId = (int)$run['id'];
            $lock = 'prepare:' . $runId;
            $owner = Lock::acquire($lock, self::PREPARE_SECONDS);
            if ($owner === false) {
                continue; // another worker is at it
            }
            try {
                Runtime::keepAlive(
                    static fn(): bool => Lock::renew($lock, self::PREPARE_SECONDS, $owner),
                    static fn() => self::prepare($run),
                );
                return true;
            } catch (Throwable $e) {
                Runtime::log('batch.prepare', $e);
                self::prepareFailed($run, $e);
                return true;
            } finally {
                Lock::release($lock, $owner);
            }
        }
        return false;
    }

    /** @param array<string,mixed> $run */
    private static function prepare(array $run): void
    {
        $runId = (int)$run['id'];
        $username = (string)$run['username'];
        $options = Runs::options($run);

        // A worker that died between handing the batch over and writing down
        // its id leaves no way to tell whether the provider has it. Sending it
        // again could pay for a whole course twice.
        if (($options['sending'] ?? false) === true) {
            self::giveUp($run, 'The worker was interrupted while it was sending this batch. It may be running at the '
                . 'provider; check there before you start these pages again.');
            return;
        }

        $project = Projects::require($username, (int)$run['project_id']);
        $profile = Profiles::data($username, (int)$run['profile_id']);
        // Planning takes a while, and a page somebody wrote in the meantime is
        // not sent: its answer would be paid for and thrown away.
        foreach (Runs::pendingItems($runId) as $item) {
            if ((string)(Pages::find((int)$run['project_id'], (int)$item['page_id'])['status'] ?? '') !== 'queued') {
                Runs::settleItem($runId, (string)$item['custom_id'], 'superseded',
                    'The page was written another way before the batch was sent, so it was left as it is.');
            }
        }
        $pageIds = array_map(static fn(array $item): int => (int)$item['page_id'], Runs::pendingItems($runId));
        if ($pageIds === []) {
            Runs::update($runId, ['status' => Runs::COMPLETED, 'finished_at' => time(), 'error' => '']);
            return;
        }
        $missing = RunManager::unplannedChapters($project, $pageIds);

        if ($missing !== []) {
            ChapterPlanner::ensure($profile, $project, $missing[0]);
            $total = max((int)($options['plans'] ?? 0), count($missing));
            // Failures are counted per step: a chapter that took three attempts
            // must not leave the next one with none.
            Runs::update($runId, [
                'counts' => json_encode(['plans' => $total, 'planned' => $total - count($missing) + 1]) ?: '{}',
                'options' => json_encode(['failures' => 0, 'retry_at' => 0] + $options) ?: '{}',
                'error' => '',
            ]);
            return;
        }

        // Stopped while the last chapter was being planned: there is nothing
        // left to send, and a batch sent now would have no run to come home to.
        if (Runs::find($username, $runId) === null) {
            return;
        }
        Runs::update($runId, ['options' => json_encode(['prepare' => true, 'sending' => true] + $options) ?: '{}']);
        $provider = self::providerFor($username, $run);
        self::submit($runId, $provider, $profile, $project, $pageIds, (string)$run['model']);
    }

    /**
     * A step that failed is taken again later, as a page is (see
     * LiveDriver::recordFailure()) - except when the batch may have reached
     * the provider. Sending it a second time could pay for a whole course
     * twice, which is for a person to decide.
     *
     * @param array<string,mixed> $run
     */
    private static function prepareFailed(array $run, Throwable $e): void
    {
        $options = Runs::options($run);
        $failures = (int)($options['failures'] ?? 0) + 1;
        $busy = LiveDriver::busyFor($e);
        $most = max(1, Config::int('app.cron_max_attempts', 3));
        $now = Runs::options(Runs::find((string)$run['username'], (int)$run['id']) ?? []);
        $maybeSent = self::isUncertain($e) && ($now['sending'] ?? false) === true;
        if ($maybeSent || LiveDriver::isFinal($e) || $failures >= ($busy === null ? $most : max($most, LiveDriver::BUSY_ATTEMPTS))) {
            self::giveUp($run, $e->getMessage());
            return;
        }
        Runs::update((int)$run['id'], [
            'options' => json_encode([
                'failures' => $failures,
                'sending' => false,
                'retry_at' => time() + LiveDriver::retryIn($failures, $busy),
            ] + $options) ?: '{}',
            'error' => mb_substr($e->getMessage(), 0, 500),
        ]);
    }

    /** Ends a batch that was never sent and gives its pages back. @param array<string,mixed> $run */
    private static function giveUp(array $run, string $why): void
    {
        $runId = (int)$run['id'];
        foreach (Runs::pendingItems($runId) as $item) {
            if (Runs::settleItem($runId, (string)$item['custom_id'], 'errored', $why)) {
                self::release((int)$run['project_id'], (int)$item['page_id']);
            }
        }
        Runs::update($runId, ['status' => Runs::FAILED, 'error' => mb_substr($why, 0, 500), 'finished_at' => time()]);
    }

    /**
     * Puts a page a stopped batch never answered back where it was.
     *
     * Only a page still marked queued is touched: one written by hand or
     * generated live while the batch ran has left that state, and its text is
     * not this run's to reset.
     */
    private static function release(int $projectId, int $pageId): void
    {
        if ((string)(Pages::find($projectId, $pageId)['status'] ?? '') === 'queued') {
            Pages::release($pageId);
        }
    }

    /** Ends a run that can never be polled again, releasing its pages. */
    private static function abandon(int $runId, string $why): void
    {
        foreach (Runs::pendingItems($runId) as $item) {
            if (Runs::settleItem($runId, (string)$item['custom_id'], 'errored', $why)) {
                PageGenerator::fail((int)$item['page_id'], $why);
            }
        }
        Runs::update($runId, [
            'status' => Runs::FAILED,
            'error' => mb_substr($why, 0, 500),
            'finished_at' => time(),
            'polled_at' => time(),
        ]);
    }

    /**
     * The same poll answer, read as expired.
     *
     * Everything the provider actually said is kept - its own word for the
     * state, its counts, any error it gave - because that is what somebody
     * diagnosing the run will want to read, and inventing a tidier story than
     * the one the provider told would make the row useless. Only CourseForge's
     * reading of it changes, from "still going" to "the window has closed",
     * which is what routes the run into settling and gets the pages that were
     * answered inside the window written before the results are deleted.
     */
    private static function expired(BatchStatus $status, BatchHandle $handle): BatchStatus
    {
        $closed = $handle->expiresAt !== null ? gmdate('Y-m-d H:i', $handle->expiresAt) . ' UTC' : 'its deadline';

        return new BatchStatus(
            BatchStatus::EXPIRED,
            $status->rawState,
            $status->total,
            $status->completed,
            $status->failed,
            $status->ref,
            $status->error !== ''
                ? $status->error
                : 'The provider\'s window closed at ' . $closed . ' with pages still queued. '
                    . 'Whatever was answered before then has been collected; the rest were never run '
                    . 'and have to be queued again.',
            $status->counts,
        );
    }

    /**
     * The same poll answer, with a word about the deadline it has run past.
     *
     * The state is left exactly as the provider gave it, so the run is not
     * settled: see poll(). Only the error changes, unless the provider gave
     * one of its own, which is kept because it is the better clue.
     */
    private static function overdue(BatchStatus $status, BatchHandle $handle): BatchStatus
    {
        $closed = $handle->expiresAt !== null ? gmdate('Y-m-d H:i', $handle->expiresAt) . ' UTC' : 'its deadline';

        return new BatchStatus(
            $status->state,
            $status->rawState,
            $status->total,
            $status->completed,
            $status->failed,
            $status->ref,
            $status->error !== ''
                ? $status->error
                : 'The provider\'s window closed at ' . $closed . ', but it still reports this batch as '
                    . ($status->rawState !== null && $status->rawState !== '' ? '"' . $status->rawState . '"' : 'unfinished')
                    . '. The run stays open so that answers it hands over late are still collected; '
                    . 'pages it never ran are released once it reports an end.',
            $status->counts,
        );
    }

    /** Why a run that was still open has nothing left to collect. */
    private static function deletedMessage(BatchHandle $handle): string
    {
        $gone = $handle->resultsExpireAt !== null
            ? ' on ' . gmdate('Y-m-d H:i', $handle->resultsExpireAt) . ' UTC'
            : '';

        return 'The provider deleted this batch\'s results' . $gone . ', before they were downloaded. '
            . 'They cannot be fetched again at any price, so these pages have to be written a second time. '
            . 'Results are only kept for weeks, so a run has to be collected while the scheduler is running.';
    }

    /**
     * The stored batch, back in the shape the provider works with.
     *
     * `remote_ref` holds the provider's own reference bag as JSON. A row
     * written before that column carried JSON decodes to nothing, which is
     * harmless: the handle comes back without a reference and the next poll
     * supplies one. The same is true of both deadlines: a row written before
     * `results_expire_at` existed reports zero, the handle treats that as
     * "unknown" rather than as "expired in 1970", and such a run is polled
     * exactly as it was before.
     *
     * @param array<string,mixed> $run
     */
    private static function handle(array $run): BatchHandle
    {
        return BatchHandle::fromStorage(
            (string)$run['remote_id'],
            (string)$run['remote_state'],
            (string)$run['remote_ref'],
            (int)$run['expires_at'],
            (int)($run['results_expire_at'] ?? 0),
        );
    }

    /** @param array<string,mixed> $run */
    private static function providerFor(string $username, array $run): BatchCapable
    {
        $profileId = $run['profile_id'] !== null ? (int)$run['profile_id'] : 0;
        if ($profileId <= 0) {
            throw HttpException::unprocessable('This run has no profile left to read its credentials from.');
        }

        $provider = Providers::fromProfile(Profiles::data($username, $profileId), (string)$run['ai_id']);
        if (!$provider instanceof BatchCapable) {
            throw HttpException::unprocessable($provider->label() . ' cannot be asked about batches.');
        }
        return $provider;
    }
}
