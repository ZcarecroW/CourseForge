<?php
declare(strict_types=1);

namespace CourseForge\Tasks;

use CourseForge\Domain\Tasks;
use CourseForge\Publish\BookStackClient;
use CourseForge\Publish\PublishBudget;
use CourseForge\Publish\PublishLease;
use CourseForge\Support\Runtime;
use Throwable;

/**
 * Works the task queue: from the scheduler, one tick at a time, or from the
 * browser, one slice at a time when there is no scheduler to do it.
 *
 * A task is claimed under a lease, worked until the budget runs out, and put
 * back with its place kept. The lease is renewed as the work goes - that is
 * what the budget's liveness callback does - and a renewal that fails means
 * the task was stopped or taken over, at which point the publisher finishes
 * the item it is on and hands back. Nothing here decides what a task does; the
 * job for its kind does that.
 */
final class Runner
{
    /** How much of a request or tick is left for the task before the slice is called off. */
    private const MARGIN_SECONDS = 2.0;

    /** The most often a slice renews its lease, which is a database write. */
    private const RENEW_EVERY_SECONDS = 5;

    /** How long a task waits when its course is being published from somewhere else. */
    private const BUSY_SECONDS = 15;

    /**
     * Works whatever is due until the deadline.
     *
     * @return array{claimed:int,finished:int,failed:int,paused:int,retried:int,errors:array<int,string>}
     */
    public static function work(float $deadline, string $by = 'cron'): array
    {
        $report = ['claimed' => 0, 'finished' => 0, 'failed' => 0, 'paused' => 0, 'retried' => 0, 'errors' => []];
        $owner = bin2hex(random_bytes(8));
        $lease = self::leaseFor($deadline);

        while (microtime(true) < $deadline - self::MARGIN_SECONDS) {
            $task = Tasks::claimNext($owner, $lease);
            if ($task === null) {
                break;
            }
            $report['claimed']++;
            try {
                $outcome = self::slice($task, $deadline, $owner, $lease, $by);
                $report[$outcome]++;
            } catch (Throwable $e) {
                $report['errors'][] = 'task ' . $task['id'] . ': ' . $e->getMessage();
            }
        }

        return $report;
    }

    /**
     * Works one particular task for one slice, at the browser's request.
     *
     * The Publish tab uses this while the scheduler is not around - not
     * configured, or not calling in - so a publish still happens, one slice
     * per request, under the same lease as a tick would take. A task the
     * scheduler is already holding is left to it.
     *
     * @return array{ran:bool,outcome:string,task:array<string,mixed>|null}
     */
    public static function runOne(int $taskId, float $deadline, string $by = 'browser'): array
    {
        $owner = bin2hex(random_bytes(8));
        $lease = self::leaseFor($deadline);

        // The sweep the scheduler makes at the top of every tick, made here
        // too. This door exists for the installation with no scheduler, and
        // there nothing else ever gives back a task whose slice died with its
        // request - a host time limit, a restart - so it stayed "running" for
        // good, and claim() refuses a task that is running, and every other
        // task of the course behind it. Safe to make from anywhere: it only
        // touches tasks whose lease has already run out, each under a
        // compare-and-set on that, and the lease is long enough to cover a
        // slice that is merely slow.
        try {
            Tasks::recover();
        } catch (Throwable $e) {
            Runtime::log('task.recover', $e);
        }

        $task = Tasks::claim($taskId, $owner, $lease);
        if ($task === null) {
            $current = Tasks::find($taskId);
            return [
                'ran' => false,
                'outcome' => $current === null ? 'missing' : ((string)$current['status'] === Tasks::RUNNING ? 'busy' : 'not-due'),
                'task' => $current === null ? null : Tasks::summary($current),
            ];
        }

        $outcome = self::slice($task, $deadline, $owner, $lease, $by);
        $after = Tasks::find($taskId);
        return ['ran' => true, 'outcome' => $outcome, 'task' => $after === null ? null : Tasks::summary($after)];
    }

    /* ------------------------------------------------------------ internals */

    /**
     * One slice of one claimed task.
     *
     * @param array<string,mixed> $row the claimed row
     * @return string finished | failed | paused | retried
     */
    private static function slice(array $row, float $deadline, string $owner, int $lease, string $by): string
    {
        $id = (int)$row['id'];
        $task = Tasks::summary($row);

        // A line that cannot be written - the task was stopped and cleared a
        // moment ago - must not break off what it is about.
        $log = static function (string $line, string $level = 'info', ?int $targetId = null) use ($id): void {
            try {
                Tasks::log($id, $line, $level, $targetId);
            } catch (Throwable $e) {
                Runtime::log('task.log', $e);
            }
        };

        // The course may be in somebody else's hands: a page being published
        // from the Content tab, a connected client, or the last slice of a
        // task that was just stopped and is still finishing its request.
        $course = PublishLease::take((int)$row['project_id']);
        if ($course === null) {
            Tasks::pause($id, $owner, $task['progress'], self::BUSY_SECONDS);
            return 'paused';
        }
        try {
            return self::publish($task, $row, $deadline, $owner, $lease, $by, $course, $log);
        } finally {
            $course->release();
        }
    }

    /**
     * The slice itself, with the task and its course both held.
     *
     * @param array<string,mixed> $task Tasks::summary() of the claimed row
     * @param array<string,mixed> $row
     * @param callable(string,string,?int):void $log
     * @return string finished | failed | paused | retried
     */
    private static function publish(
        array $task,
        array $row,
        float $deadline,
        string $owner,
        int $lease,
        string $by,
        PublishLease $course,
        callable $log,
    ): string {
        $id = (int)$row['id'];

        if ((int)$row['attempts'] === 0 && $task['progress'] === []) {
            $log(self::openingLine($task, $by), 'info', null);
        }

        $budget = new PublishBudget(
            $deadline - self::MARGIN_SECONDS,
            static fn(): bool => Tasks::renew($id, $owner, $lease) && $course->keep(),
            (float)self::RENEW_EVERY_SECONDS,
        );

        try {
            $result = match ($task['kind']) {
                Tasks::KIND_PUBLISH, Tasks::KIND_LINKS => PublishJob::slice($task, $budget, $log),
                default => ['status' => 'failed', 'progress' => [], 'error' => 'Unknown task kind "' . $task['kind'] . '".', 'delay' => 0],
            };
        } catch (Throwable $e) {
            // The job itself broke rather than one wiki: a bug, or the
            // database going away. Counted as an attempt, with the place kept
            // as far as it got before this slice - and held to the same limit
            // as any other attempt. This path used to retry whatever the count
            // said, so a task that broke the same way every time was tried
            // again every quarter of an hour for ever.
            Runtime::log('task.slice', $e);
            $attempt = (int)$row['attempts'] + 1;
            $exhausted = $attempt >= max(1, (int)($row['max_attempts'] ?? Tasks::maxAttempts()));
            $result = [
                'status' => $exhausted ? 'failed' : 'retry',
                'progress' => $task['progress'],
                'error' => $e->getMessage(),
                'delay' => Tasks::backoff($attempt),
            ];
            $log('Stopped by an error in CourseForge: ' . $e->getMessage(), 'error', null);
            if ($exhausted) {
                $log('Given up after ' . $attempt . ' attempt' . ($attempt === 1 ? '' : 's') . '. '
                    . 'Everything that succeeded is kept; press Retry to try the rest again.', 'error', null);
            }
        }

        // Nobody wants this any more: it was stopped, or the lease was taken
        // over. Whatever was written stays; the row is somebody else's now.
        if ($budget->lost()) {
            $log('Stopped.', 'warn', null);
            return 'paused';
        }

        switch ($result['status']) {
            case 'done':
                Tasks::finish($id, $owner, $result['progress'], Tasks::DONE);
                $log('Done.', 'done', null);
                return 'finished';
            case 'failed':
                Tasks::finish($id, $owner, $result['progress'], Tasks::FAILED, $result['error']);
                return 'failed';
            case 'retry':
                Tasks::retryLater($id, $owner, $result['progress'], $result['error'], (int)$result['delay']);
                return 'retried';
            default:
                Tasks::pause($id, $owner, $result['progress'], (int)$result['delay']);
                return 'paused';
        }
    }

    /**
     * How long a claim is good for between two renewals.
     *
     * It used to be the slice plus a minute and a half - about two minutes -
     * and it was renewed only between items. One item is a read and a write
     * of up to `app.bookstack_timeout_seconds` each, four minutes apiece by
     * default, and more for a book and its shelf. A wiki that was slow rather
     * than dead let the lease lapse in the middle of an item, the sweep handed
     * the task to the next worker, and that worker started the same item again
     * from the last saved place - creating the page the first one was still
     * creating, so the wiki ended up with two of it.
     *
     * The claim is now renewed before every request to the wiki as well (see
     * PublishBudget::keepAlive()), so what it has to outlast is the longest
     * stretch between two renewals: one request with its connection, the time
     * spent waiting out a rate limit, and the throttle on renewing. Covering
     * one request rather than a whole item keeps a worker that really died
     * from holding its task for half an hour.
     */
    private static function leaseFor(float $deadline): int
    {
        $between = self::RENEW_EVERY_SECONDS + BookStackClient::requestSeconds() + BookStackClient::RETRY_SECONDS + 30;

        return (int)max(120, ceil($deadline - microtime(true)) + 90, $between);
    }

    /** @param array<string,mixed> $task */
    private static function openingLine(array $task, string $by): string
    {
        $what = $task['kind'] === Tasks::KIND_LINKS ? 'Resolving auto links' : 'Publishing';
        $params = $task['params'];
        $scope = (string)($params['scope'] ?? 'all');
        $detail = match ($scope) {
            'book' => ', book metadata only',
            'chapter' => ', one chapter',
            'page' => ', one page',
            default => '',
        };
        $force = !empty($params['force']) ? ', forcing every item' : '';
        $who = $task['created_by'] !== '' ? ' - asked for by ' . $task['created_by'] : '';
        $where = $by === 'browser' ? ' (started from the browser)' : ' (started by the scheduler)';
        return $what . $detail . $force . $who . $where . '.';
    }
}
