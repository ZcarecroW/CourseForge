<?php
declare(strict_types=1);

namespace CourseForge\Domain;

use CourseForge\Ai\Usage;
use CourseForge\Support\Db;
use CourseForge\Support\Runtime;
use Throwable;

/**
 * What writing a course has actually used.
 *
 * An estimate is made before a run and is a guess about words. This is the
 * other half: every request, as its provider counted it, filed under what it
 * was for. It is what lets somebody see whether the chapter plans or the pages
 * are the expensive part of a course, and whether another quality level paid
 * for itself.
 *
 * Tokens and searches only, never money. Prices differ per model, per account
 * and per month, and a number with a currency on it that is wrong is worse
 * than none.
 */
final class UsageLog
{
    /** What a request can be for, in the order a course goes through them. */
    public const KINDS = [
        'briefing' => 'Course briefing',
        'outline' => 'Outline and scopes',
        'plan' => 'Chapter plans',
        'page' => 'Pages',
        'review' => 'Checks and corrections',
    ];

    /**
     * Files one request. Never the reason a page is lost: the page has been
     * paid for by the time this runs, and a full disk is not worth it.
     *
     * @param array{project_id?:int,chapter_id?:int|null,page_id?:int|null,kind?:string} $for
     * @param array<string,int> $usage
     */
    public static function record(array $for, string $model, array $usage, bool $queued = false): void
    {
        if (($for['project_id'] ?? 0) < 1 || Usage::isEmpty($usage)) {
            return;
        }
        try {
            Db::run(
                'INSERT INTO ai_usage (project_id, chapter_id, page_id, kind, model, queued, input, cache_read,
                    cache_write, output, reasoning, searches, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    (int)$for['project_id'], $for['chapter_id'] ?? null, $for['page_id'] ?? null,
                    (string)($for['kind'] ?? 'page'), $model, $queued ? 1 : 0,
                    $usage['input'], $usage['cache_read'], $usage['cache_write'],
                    $usage['output'], $usage['reasoning'], $usage['searches'], time(),
                ]
            );
        } catch (Throwable $e) {
            Runtime::log('usage.record', $e);
        }
    }

    /**
     * What a course has used so far, by kind, and what one page took on average.
     *
     * @return array{requests:int,kinds:array<int,array<string,mixed>>,total:array<string,int>,models:string[],per_page:array<string,int>|null}
     */
    public static function summary(int $projectId): array
    {
        $sums = 'COUNT(*) AS requests, SUM(input) AS input, SUM(cache_read) AS cache_read, SUM(cache_write) AS cache_write,
                 SUM(output) AS output, SUM(reasoning) AS reasoning, SUM(searches) AS searches, SUM(queued) AS queued';
        $rows = [];
        foreach (Db::rows("SELECT kind, $sums FROM ai_usage WHERE project_id = ? GROUP BY kind", [$projectId]) as $row) {
            $rows[(string)$row['kind']] = array_map('intval', array_diff_key($row, ['kind' => 1]));
        }

        $kinds = [];
        $total = Usage::NONE;
        $requests = 0;
        foreach (self::KINDS as $kind => $label) {
            if (isset($rows[$kind])) {
                $kinds[] = ['kind' => $kind, 'label' => $label] + $rows[$kind];
                $total = Usage::add($total, $rows[$kind]);
                $requests += $rows[$kind]['requests'];
            }
        }

        // Per page written rather than per request: a page that was written
        // three times is one page, and what it cost is all three.
        $pages = (int)(Db::row(
            "SELECT COUNT(DISTINCT page_id) AS n FROM ai_usage WHERE project_id = ? AND kind = 'page' AND page_id IS NOT NULL",
            [$projectId]
        )['n'] ?? 0);

        return [
            'requests' => $requests,
            'kinds' => $kinds,
            'total' => $total,
            'models' => array_column(Db::rows(
                'SELECT model, COUNT(*) AS n FROM ai_usage WHERE project_id = ? GROUP BY model ORDER BY n DESC',
                [$projectId]
            ), 'model'),
            'per_page' => $pages > 0
                ? array_map(static fn(int $sum): int => intdiv($sum, $pages), $total)
                : null,
        ];
    }
}
