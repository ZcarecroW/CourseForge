<?php
declare(strict_types=1);

namespace CourseForge\Tasks;

use CourseForge\Domain\Tasks;
use CourseForge\Publish\PublishBudget;
use CourseForge\Publish\PublishFailure;
use CourseForge\Publish\Publisher;
use CourseForge\Support\HttpException;
use CourseForge\Support\Runtime;
use CourseForge\Support\Text;
use Throwable;

/**
 * One slice of a publish or a link pass, worked by the scheduler.
 *
 * A task holds, per wiki, where the work stands: not started, part way through
 * with the exact item it stopped at, finished, or failed with the reason. A
 * slice takes the wikis in order - those that failed last time at the end -
 * skips the finished ones, carries on with the one that was interrupted, and
 * stops when the budget runs out. A wiki that fails does not stop the others -
 * its failure is written down, the next wiki is tried, and at the end of the
 * slice the task is put back for later with everything it achieved kept. The
 * next attempt does not start over: it picks up each failed wiki at the item
 * it was writing when the failure happened.
 *
 * Only a refusal at the door - the course has no profile, no destination, no
 * credentials for one of them - ends a task at once. Those are things a person
 * has to fix, and trying again every minute would only make the log longer.
 */
final class PublishJob
{
    /** The least a wiki that asked for a pause is left alone for. */
    private const LIMITED_SECONDS = 15;

    /**
     * @param array<string,mixed> $task a row summary from Tasks
     * @param callable(string,string,?int):void $log line, level, target id
     * @return array{status:string,progress:array<string,mixed>,error:string,delay:int}
     *         status is done | paused | retry | failed
     */
    public static function slice(array $task, PublishBudget $budget, callable $log): array
    {
        $params = is_array($task['params'] ?? null) ? $task['params'] : [];
        $progress = is_array($task['progress'] ?? null) ? $task['progress'] : [];
        $progress['targets'] = is_array($progress['targets'] ?? null) ? $progress['targets'] : [];

        $kind = (string)$task['kind'];
        $scope = (string)($params['scope'] ?? 'all');
        $itemId = isset($params['item_id']) && is_numeric($params['item_id']) ? (int)$params['item_id'] : null;
        $force = (bool)($params['force'] ?? false);
        $wanted = self::targetIds($params);

        try {
            $publisher = Publisher::open((string)$task['username'], (int)$task['project_id'], $wanted);
        } catch (HttpException $e) {
            // Refused before anything was contacted: a course with no profile,
            // no destination, a destination its profile no longer defines.
            // Nothing a retry can change.
            $log($e->getMessage(), 'error', null);
            return ['status' => 'failed', 'progress' => $progress, 'error' => $e->getMessage(), 'delay' => 0];
        }

        $paused = false;
        $failed = [];
        $limited = 0;       // the longest pause a wiki has asked for

        // The wikis that failed last time go last. A wiki that fails slowly -
        // a connect timeout, a gateway that answers after a minute - can use up
        // the whole slice on its own, and taken first it did so on every
        // attempt: the slice ran out before the next wiki was reached, the
        // task came back as merely paused, no attempt was counted and nothing
        // backed off, and the healthy wiki behind it was never published to at
        // all. Last, a failing wiki only gets the time the others leave. One
        // that asked to be left alone for a while comes after those that did not.
        $targets = $publisher->targets();
        $rank = static function (array $target) use ($progress): int {
            $state = $progress['targets'][(int)$target['id']] ?? [];
            return ($state['status'] ?? '') === 'failed' ? 2 : (empty($state['limited']) ? 0 : 1);
        };
        usort($targets, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));

        foreach ($targets as $target) {
            $targetId = (int)$target['id'];
            $state = is_array($progress['targets'][$targetId] ?? null) ? $progress['targets'][$targetId] : [];
            $state += ['status' => 'pending', 'work' => [], 'error' => '', 'failures' => 0];

            if ($state['status'] === 'done') {
                continue;
            }
            if ($budget->exhausted()) {
                $paused = true;
                break;
            }

            $name = $publisher->nameOf($target);
            // Not after a rate limit: a course of many pages meets one every
            // minute, and the log is about what happened to the pages.
            if (empty($state['limited'])) {
                $log(self::opening($kind, $state, $name), 'info', $targetId);
            }
            $state['limited'] = false;

            $emit = static function (string $line, string $level) use ($log, $targetId): void {
                $log($line, $level, $targetId);
            };

            try {
                $work = is_array($state['work']) ? $state['work'] : [];
                $result = $kind === Tasks::KIND_LINKS
                    ? $publisher->resolveTarget($target, $force, $work, $budget, $emit)
                    : $publisher->pushTarget($target, $scope, $itemId, $force, $work, $budget, $emit);

                $state['work'] = $result['state'];
                $state['links'] = $result['links'];
                $state['error'] = '';

                if ($result['done']) {
                    $state['status'] = 'done';
                    $state['finished_at'] = time();
                    $log('Finished ' . $name . '.', 'done', $targetId);
                } else {
                    $state['status'] = 'partial';
                    $paused = true;
                }
            } catch (Throwable $e) {
                // The place the walk had reached travels with the failure, so
                // the next attempt starts at the item that broke rather than
                // at the book.
                if ($e instanceof PublishFailure) {
                    // Unless what it was writing into is gone - somebody
                    // deleted the book or the chapter in the wiki meanwhile.
                    // Then the walk starts at the book again, which puts back
                    // whatever is missing and leaves alone what is not.
                    $state['work'] = in_array($e->status(), [404, 422], true) ? [] : $e->state;
                }

                // A wiki that says "too many requests" has not failed: it has
                // asked to be left alone for the rest of its minute, and the
                // client has already waited as long as the slice allowed. So it
                // is put off to the next slice with its place kept, exactly as
                // if the slice had run out of time - counting it as an attempt
                // would give up on a large course for the crime of being large.
                if (self::rateLimited($e)) {
                    $asked = $e instanceof PublishFailure ? $e->retryAfter() : 0;
                    $limited = max($limited, self::LIMITED_SECONDS, min(600, $asked));
                    $state['status'] = 'partial';
                    $state['error'] = '';
                    $state['limited'] = true;
                    $log(ucfirst($name) . ' asked for a pause: its API allows a fixed number of requests a minute. '
                        . 'Carrying on in ' . $limited . ' seconds.', 'warn', $targetId);
                    $progress['targets'][$targetId] = $state;
                    continue; // the other wikis have not asked for anything
                }

                Runtime::log('task.publish', $e);
                $state['status'] = 'failed';
                $state['error'] = $e->getMessage();
                $state['failures'] = (int)$state['failures'] + 1;
                $state['failed_at'] = time();
                $failed[] = $name . ': ' . $e->getMessage();
                $log('Failed: ' . $e->getMessage(), 'error', $targetId);
            }

            $progress['targets'][$targetId] = $state;

            if ($paused) {
                break;
            }
        }

        // What the wikis now hold, copied back onto the course after every
        // slice, so the badges follow the work rather than the task.
        try {
            $publisher->settle();
        } catch (Throwable $e) {
            Runtime::log('task.settle', $e);
        }

        // Paused only when nothing failed. A slice in which a wiki failed is an
        // attempt whether or not the slice also ran out of time, and it is
        // counted and backed off like one; whatever was part way through keeps
        // its place and carries on at the retry.
        if (($paused || $limited > 0) && $failed === []) {
            // Out of time means carry on with the next tick. Waiting for a
            // wiki means leaving it alone for as long as it asked: a task that
            // came back at once was claimed again hundreds of times a tick.
            return ['status' => 'paused', 'progress' => $progress, 'error' => '', 'delay' => $paused ? 0 : $limited];
        }

        if ($failed !== []) {
            $attempt = (int)($task['attempts'] ?? 0) + 1;
            $max = max(1, (int)($task['max_attempts'] ?? Tasks::maxAttempts()));
            $summary = count($failed) === 1
                ? $failed[0]
                : count($failed) . ' destinations could not be published to. ' . $failed[0];

            if ($attempt >= $max) {
                $log(
                    'Given up after ' . $attempt . ' attempt' . ($attempt === 1 ? '' : 's') . '. '
                    . 'Everything that succeeded is kept; press Retry to try the rest again.',
                    'error',
                    null
                );
                return ['status' => 'failed', 'progress' => $progress, 'error' => $summary, 'delay' => 0];
            }

            $delay = Tasks::backoff($attempt);
            $log(
                'Will try again in ' . self::duration($delay) . ' from where it stopped (attempt ' . $attempt
                . ' of ' . $max . ').',
                'warn',
                null
            );
            return ['status' => 'retry', 'progress' => $progress, 'error' => $summary, 'delay' => $delay];
        }

        return ['status' => 'done', 'progress' => $progress, 'error' => '', 'delay' => 0];
    }

    /** Whether a wiki's failure was its rate limit - an HTTP 429 that outlasted the client's waiting. */
    private static function rateLimited(Throwable $e): bool
    {
        if ($e instanceof PublishFailure) {
            return $e->status() === 429;
        }
        return $e instanceof HttpException && $e->status() === 429;
    }

    /**
     * The wikis a task is aimed at, or null for every one that is on.
     *
     * @param array<string,mixed> $params
     * @return array<int,int>|null
     */
    private static function targetIds(array $params): ?array
    {
        $ids = $params['target_ids'] ?? null;
        if (!is_array($ids) || $ids === []) {
            return null;
        }
        $clean = [];
        foreach ($ids as $id) {
            $clean[] = Text::id($id);
        }
        $clean = array_values(array_filter($clean));
        return $clean === [] ? null : $clean;
    }

    /** The first line a wiki gets in a slice: what is about to happen to it. */
    private static function opening(string $kind, array $state, string $name): string
    {
        $verb = $kind === Tasks::KIND_LINKS ? 'Resolving links in' : 'Publishing to';
        return match ($state['status']) {
            'failed' => 'Trying ' . $name . ' again from where it stopped.',
            'partial' => 'Continuing with ' . $name . '.',
            default => $verb . ' ' . $name . '…',
        };
    }

    private static function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . ' seconds';
        }
        $minutes = intdiv($seconds, 60);
        return $minutes . ' minute' . ($minutes === 1 ? '' : 's');
    }
}
