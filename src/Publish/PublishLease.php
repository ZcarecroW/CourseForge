<?php
declare(strict_types=1);

namespace CourseForge\Publish;

use CourseForge\Support\Lock;

/**
 * One push of a course at a time, whoever asked for it.
 *
 * A course can be published from the Publish tab, by the scheduler, with the
 * button on a single page, and by a connected client - and by the same client
 * a second time, when its first call took longer than it was prepared to wait
 * while the server went on working. Two pushes side by side each find a page
 * that is not in the wiki yet, and both create it. The task queue only ever
 * guarded one task against another.
 *
 * A lease rather than a lock, because the process holding it can be killed at
 * any moment. It is renewed before every request to a wiki (see
 * PublishBudget), so it has to outlast one request and no more.
 */
final class PublishLease
{
    private function __construct(private readonly string $name, private readonly string $owner)
    {
    }

    /** Null when somebody else is publishing this course. */
    public static function take(int $projectId): ?self
    {
        $owner = Lock::acquire(self::nameFor($projectId), self::seconds());
        return $owner === false ? null : new self(self::nameFor($projectId), $owner);
    }

    /** Still ours. False means it ran out and somebody else has taken it. */
    public function keep(): bool
    {
        return Lock::renew($this->name, self::seconds(), $this->owner);
    }

    public function release(): void
    {
        Lock::release($this->name, $this->owner);
    }

    /** What to tell somebody whose push has to wait. */
    public static function refusal(int $projectId): string
    {
        $minutes = max(1, (int)ceil(Lock::heldFor(self::nameFor($projectId)) / 60));
        return 'This course is being published right now - by the scheduler, in another window or by a connected '
            . 'client. Nothing was sent. Wait until that is finished and publish again. If nothing is running any '
            . 'more, the course is free again in ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ' at the latest.';
    }

    private static function nameFor(int $projectId): string
    {
        return 'publish:' . $projectId;
    }

    /** One request with its connection, the time spent waiting out a rate limit, and a margin. */
    private static function seconds(): int
    {
        return BookStackClient::requestSeconds() + BookStackClient::RETRY_SECONDS + 30;
    }
}
