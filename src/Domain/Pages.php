<?php
declare(strict_types=1);

namespace CourseForge\Domain;

use CourseForge\Publish\Targets;
use CourseForge\Support\Db;
use CourseForge\Support\HttpException;
use CourseForge\Support\Text;

/** Page rows plus the shapes the API hands to the browser. */
final class Pages
{
    private const WRITABLE = [
        'idx', 'chapter_id', 'title', 'scope', 'content', 'extra_context', 'settings',
        'status', 'error', 'review',
    ];

    /** @return array<string,mixed>|null */
    public static function find(int $projectId, int $id): ?array
    {
        return Db::row('SELECT * FROM pages WHERE project_id = ? AND id = ?', [$projectId, $id]);
    }

    /** @return array<string,mixed> */
    public static function require(int $projectId, int $id): array
    {
        return self::find($projectId, $id) ?? throw HttpException::notFound('Page not found.');
    }

    /**
     * Every page of a course in reading order, enriched with its chapter and a
     * running index – the shape the page generator needs.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function ordered(int $projectId): array
    {
        $rows = Db::rows(
            'SELECT p.*, c.title AS chapter_title, c.description AS chapter_description,
                    c.idx AS chapter_idx, c.settings AS chapter_settings
               FROM pages p JOIN chapters c ON c.id = p.chapter_id
              WHERE p.project_id = ? ORDER BY c.idx, p.idx',
            [$projectId]
        );
        foreach ($rows as $i => $row) {
            $rows[$i]['global_idx'] = $i;
        }
        return $rows;
    }

    /**
     * ordered() without the text of every page.
     *
     * What writing one page needs to know about the others is where they sit,
     * what they are called and what they own - not what they say. ordered()
     * carries every page's Markdown, and the page prompt used to call it once
     * per page: a batch of a hundred and forty pages read the whole book a
     * hundred and forty times over to build prompts that use none of it.
     * `written` says whether a page has text, which is all a page brief asks.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function outline(int $projectId): array
    {
        $rows = Db::rows(
            "SELECT p.id, p.chapter_id, p.idx, p.title, p.scope, p.extra_context, p.settings, p.status,
                    " . self::hasText('p') . " AS written,
                    c.title AS chapter_title, c.description AS chapter_description,
                    c.idx AS chapter_idx, c.settings AS chapter_settings
               FROM pages p JOIN chapters c ON c.id = p.chapter_id
              WHERE p.project_id = ? ORDER BY c.idx, p.idx",
            [$projectId]
        );
        foreach ($rows as $i => $row) {
            $rows[$i]['global_idx'] = $i;
            $rows[$i]['written'] = (int)$row['written'] === 1;
        }
        return $rows;
    }

    /**
     * SQL for "this page has text", by the rule trim() has in PHP. SQLite's own
     * takes away spaces and nothing else, and a page emptied down to a line
     * break counted as written in one place and as unwritten in the next.
     */
    public static function hasText(string $table = 'pages'): string
    {
        return 'TRIM(' . $table . ".content, ' ' || char(9, 10, 11, 13)) <> ''";
    }

    /**
     * The text of a handful of pages, by id.
     *
     * @param int[] $ids
     * @return array<int,string> page id => Markdown
     */
    public static function contents(int $projectId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $out = [];
        foreach (Db::rows(
            'SELECT id, content FROM pages WHERE project_id = ? AND id IN (' . $placeholders . ')',
            [$projectId, ...$ids]
        ) as $row) {
            $out[(int)$row['id']] = (string)$row['content'];
        }
        return $out;
    }

    /**
     * Changes a page that still holds the text the change was worked out from.
     *
     * For a pass over a whole course, which reads every page first and gets to
     * the last one seconds later. False when somebody wrote the page in
     * between: theirs is the newer text and stays.
     *
     * @param array<string,mixed> $fields
     */
    public static function updateFrom(int $id, string $content, array $fields): bool
    {
        return Db::transaction(static function () use ($id, $content, $fields): bool {
            if ((string)(Db::row('SELECT content FROM pages WHERE id = ?', [$id])['content'] ?? '') !== $content) {
                return false;
            }
            self::update($id, $fields);
            return true;
        });
    }

    /** A page in one of these states is in somebody's hands: a run's, or a request's that is writing it now. */
    public const BUSY = ['queued', 'generating'];

    /**
     * Gives up on pages whose writing was cut short by a restart or a fatal
     * error, so that they can be written again.
     *
     * Looked for first: an UPDATE that finds nothing takes the write lock all
     * the same, and opening a course then waited for whoever was writing.
     */
    public static function releaseLost(int $projectId): void
    {
        $lost = [$projectId, self::lostSince()];
        if (Db::row("SELECT 1 FROM pages WHERE project_id = ? AND status = 'generating' AND updated_at < ? LIMIT 1", $lost) !== null) {
            Db::run(
                "UPDATE pages SET status = 'error',
                        error = 'Generation did not finish (server restart or timeout). Please retry.'
                  WHERE project_id = ? AND status = 'generating' AND updated_at < ?",
                $lost
            );
        }
    }

    /** Whoever is writing a page says so every few seconds. See Runtime::keepAlive(). */
    public static function stillWriting(int $id): void
    {
        Db::run("UPDATE pages SET updated_at = ? WHERE id = ? AND status = 'generating'", [time(), $id]);
    }

    /**
     * A page of which nothing has been heard since before this has nobody
     * writing it any more: the host ended the request, or the machine was
     * restarted. Not longer than somebody is willing to wait before they press
     * the button again.
     */
    private static function lostSince(): int
    {
        return time() - 180;
    }

    /**
     * Marks a page as being written, for whoever is about to write it. False
     * when it is not free: waiting in a run, or in somebody else's hands.
     *
     * Asking and taking are one statement, because two that find a page free at
     * the same moment both send it, and both answers are paid for. A page left
     * behind by a process that died is free again after a while.
     */
    public static function take(int $projectId, int $id): bool
    {
        return Db::run(
            "UPDATE pages SET status = 'generating', error = '', updated_at = ?
              WHERE id = ? AND project_id = ?
                AND (status NOT IN ('queued', 'generating') OR (status = 'generating' AND updated_at < ?)
                     OR (status = 'queued' AND NOT EXISTS (
                         SELECT 1 FROM batch_items i WHERE i.page_id = pages.id AND i.status IN ('pending', 'working'))))",
            [time(), $id, $projectId, self::lostSince()]
        )->rowCount() > 0;
    }

    /**
     * Changes a page only while it is in one of these states, so that whoever
     * wrote it in the meantime is not written over.
     *
     * @param string[] $states
     * @param array<string,mixed> $fields
     */
    public static function updateWhile(int $id, array $states, array $fields): bool
    {
        return Db::transaction(static function () use ($id, $states, $fields): bool {
            if (!in_array((string)(Db::row('SELECT status FROM pages WHERE id = ?', [$id])['status'] ?? ''), $states, true)) {
                return false;
            }
            self::update($id, $fields);
            return true;
        });
    }

    /** Puts a page nobody is writing any more back: written if it holds text, and otherwise waiting to be. */
    public static function release(int $id): void
    {
        Db::run(
            "UPDATE pages SET status = CASE WHEN " . self::hasText() . " THEN 'generated' ELSE 'pending' END, error = '', updated_at = ?
              WHERE id = ? AND status IN ('queued', 'generating')",
            [time(), $id]
        );
    }

    /** @param array<string,mixed> $fields */
    public static function update(int $id, array $fields): void
    {
        $set = [];
        $args = [];
        foreach ($fields as $key => $value) {
            if (in_array($key, self::WRITABLE, true)) {
                $set[] = $key . ' = ?';
                $args[] = $value;
            }
        }
        if ($set === []) {
            return;
        }
        // The page is found in its chapter's plan by its title.
        $before = array_key_exists('title', $fields) ? Db::row('SELECT title, chapter_id FROM pages WHERE id = ?', [$id]) : null;
        $set[] = 'updated_at = ?';
        $args[] = time();
        $args[] = $id;
        Db::run('UPDATE pages SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
        if ($before !== null) {
            ChapterPlans::renamePage((int)$before['chapter_id'], (string)$before['title'], (string)$fields['title']);
        }
    }

    /** @return array{features:array<string,int>,params:array<string,int|string>} */
    public static function settings(array $page): array
    {
        return Details::decode((string)($page['settings'] ?? '{}'));
    }

    /** @param array<string,mixed> $features @param array<string,mixed> $params */
    public static function patchDetails(int $projectId, int $id, array $features, array $params): void
    {
        // The read and the write are one transaction. They used to be two
        // separate statements over a whole JSON column, so two overlapping
        // toggles both started from the same stored document and the second
        // wrote the first one away - silently, with a 200 each. SQLite
        // serialises writers, so inside a transaction the second read sees
        // what the first committed.
        Db::transaction(static function () use ($projectId, $id, $features, $params): void {
            $page = self::require($projectId, $id);
            $patched = Details::patch(self::settings($page), $features, $params);
            self::update($id, ['settings' => Details::encode($patched)]);
        });
    }

    /* ------------------------------------------------------------- shaping */

    /**
     * The summary shape used inside the project tree. Deliberately without
     * `content`: a 50-chapter course would otherwise ship megabytes of Markdown
     * on every refresh. The editor loads one page at a time instead.
     *
     * @param array<string,mixed> $page
     * @param array<int,array<string,mixed>> $ownTags
     * @param array<int,array<string,mixed>> $effectiveTags
     * @param array{features:array<string,int>,params:array<string,int|string>} $projectSettings
     * @param array{features:array<string,int>,params:array<string,int|string>} $chapterSettings
     * @return array<string,mixed>
     */
    public static function summary(
        array $page,
        array $ownTags,
        array $effectiveTags,
        array $projectSettings,
        array $chapterSettings,
        string $renderedContent,
        array $profileSettings = ['features' => [], 'params' => []],
    ): array {
        $content = (string)$page['content'];
        $pushedHash = (string)$page['pushed_hash'];
        $bsId = $page['bs_id'] !== null ? (int)$page['bs_id'] : null;

        return [
            'id' => (int)$page['id'],
            'chapter_id' => (int)$page['chapter_id'],
            'idx' => (int)$page['idx'],
            'title' => (string)$page['title'],
            'scope' => (string)($page['scope'] ?? ''),
            'status' => (string)$page['status'],
            'error' => (string)$page['error'],
            'has_content' => trim($content) !== '',
            'has_context' => trim((string)$page['extra_context']) !== '',
            'word_count' => Text::words($content),
            'link_markers' => AutoLinker::countMarkers($content),
            'bs_id' => $bsId,
            'bs_url' => (string)$page['bs_url'],
            'pushed' => $bsId !== null,
            // A page with no text is never pushed - the publisher skips it - so
            // a published page somebody emptied would otherwise differ from its
            // fingerprint for ever, and say "out of sync" through every push.
            // One moved to another chapter or another place is out of sync as
            // well: the next push moves it. The row mirrors the first
            // destination, where the page was left included.
            'dirty' => $bsId !== null && trim($content) !== ''
                && ($pushedHash !== self::pushHash((string)$page['title'], $renderedContent, $effectiveTags)
                    || Targets::displaced($page, 'page', $page)),
            'updated_at' => (int)$page['updated_at'],
            'tags' => $ownTags,
            'effective_tags' => $effectiveTags,
            'details' => Details::describe(self::settings($page), $profileSettings, $projectSettings, $chapterSettings),
        ];
    }

    /**
     * The full shape for the editor: everything from summary() plus the text.
     *
     * @return array<string,mixed>
     */
    public static function detail(int $projectId, int $id): array
    {
        $page = self::require($projectId, $id);
        $project = Db::row('SELECT settings, username, profile_id FROM projects WHERE id = ?', [$projectId])
            ?? ['settings' => '{}', 'username' => '', 'profile_id' => null];
        $chapter = Chapters::require($projectId, (int)$page['chapter_id']);

        $resolved = Tags::resolved($projectId);
        $effectiveTags = $resolved['effective']['page'][(int)$page['id']] ?? [];
        $rendered = AutoLinker::render((string)$page['content'], LinkIndex::forProject($projectId), (int)$page['id']);

        $summary = self::summary(
            $page,
            $resolved['own']['page'][(int)$page['id']] ?? [],
            $effectiveTags,
            Details::decode((string)$project['settings']),
            Chapters::settings($chapter),
            $rendered,
            Projects::profileSettings($project),
        );

        return $summary + [
            'content' => (string)$page['content'],
            // What an editor sends back with the text it changed, so that a
            // save can tell whether it is changing the text it has read.
            'content_hash' => self::contentHash($page),
            'extra_context' => (string)$page['extra_context'],
            'rendered_links' => $rendered !== (string)$page['content'],
            // What a check changed after the page was written, or null.
            'review' => json_decode((string)($page['review'] ?? ''), true),
        ];
    }

    /** @param array<string,mixed> $page */
    public static function contentHash(array $page): string
    {
        return Text::hash((string)$page['content']);
    }

    /**
     * The fingerprint of what actually gets pushed. Auto links are resolved
     * before hashing, so publishing a link change is detected as "out of sync"
     * exactly once.
     *
     * @param array<int,array<string,mixed>> $effectiveTags
     */
    public static function pushHash(string $title, string $renderedContent, array $effectiveTags): string
    {
        return Text::hash($title, $renderedContent, Tags::signature($effectiveTags));
    }
}
