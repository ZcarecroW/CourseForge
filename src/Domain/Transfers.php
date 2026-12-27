<?php
declare(strict_types=1);

namespace CourseForge\Domain;

use CourseForge\Publish\Targets;
use CourseForge\Security\Users;
use CourseForge\Support\Db;
use CourseForge\Support\HttpException;
use CourseForge\Support\Text;

/**
 * Handing a course to another account.
 *
 * Moving a course is not one `UPDATE`. A course sits at the centre of five
 * things that are all owned per account, and four of them break quietly if
 * only the course moves:
 *
 *   - **the profile** carries an API key and belongs to the old owner, so it is
 *     cleared rather than shared. The new owner chooses one of their own.
 *   - **the run history** is stored with the owner's name on it, and
 *     `Runs::forProject()` looks it up by that name - so a course whose runs
 *     stayed behind appears to the new owner never to have been generated.
 *   - **the tasks** - a publish or a link pass - carry the owner's name too,
 *     and a slice opens the course under it.
 *   - **the tag links** point at the old owner's library, and `Tags::require()`
 *     filters by owner - so the new owner gets "Tag not found" on their own
 *     course. Each linked tag is matched by name in the receiving library, or
 *     created there, and the links are re-pointed.
 *   - **the published book** is untouched, because it lives in BookStack and
 *     CourseForge does not own it. Publishing again needs a profile with a
 *     BookStack instance of the same name - and a course that publishes to
 *     several needs one defining all of them.
 *
 * This exists as its own class because two front doors do it - the HTTP route
 * and the MCP tool - and a transfer that is complete on one and partial on the
 * other is exactly the kind of difference nobody finds until the data is wrong.
 */
final class Transfers
{
    /**
     * Moves one course, with everything that has to move with it.
     *
     * @return array{from:string,to:string,runs:int,tags:int,tags_created:int,cleared_profile:bool,value_changes:string[],notes:string[]}
     */
    public static function course(int $projectId, string $to): array
    {
        $project = Db::row('SELECT * FROM projects WHERE id = ?', [$projectId]);
        if ($project === null) {
            throw HttpException::notFound('Course not found.');
        }
        $from = (string)$project['username'];

        $target = Users::require($to);
        $to = (string)$target['username'];

        if (strcasecmp($from, $to) === 0) {
            throw HttpException::unprocessable('This course already belongs to ' . $to . '.');
        }
        if ((int)$target['disabled'] === 1) {
            throw HttpException::unprocessable('The account "' . $to . '" is disabled and cannot own a course.');
        }

        // A run in flight is billed to the old owner's AI account and cannot be
        // handed over with the course, so the transfer waits for it.
        foreach (Runs::open($from) as $run) {
            if ((int)$run['project_id'] === $projectId) {
                throw HttpException::unprocessable(
                    'This course has a generation run in progress. Let it finish or stop it first - a run in '
                    . 'flight is billed to ' . $from . "'s AI account and cannot be handed over with the course."
                );
            }
        }

        $hadProfile = $project['profile_id'] !== null;

        // What the profile decided for the course - its quality level, how long
        // its pages are - is written into the course before it loses the
        // profile. It would otherwise go on, unasked, with the defaults of the
        // installation, which may cost several times as much.
        $decided = Projects::profileSettings($project);
        $own = Projects::settings($project);
        $taken = ['features' => $own['features'] + $decided['features'], 'params' => $own['params'] + $decided['params']];

        $moved = Db::transaction(static function () use ($projectId, $to, $taken): array {
            Db::run(
                'UPDATE projects SET username = ?, profile_id = NULL, settings = ?, updated_at = ? WHERE id = ?',
                [$to, Details::encode($taken), time(), $projectId]
            );

            $runs = Db::run('UPDATE batch_jobs SET username = ? WHERE project_id = ?', [$to, $projectId])->rowCount();

            // A task names the owner it works as, and every slice opens the
            // course under that name. One left behind looked the course up
            // under the old owner, found nothing, and ended with "Course not
            // found" - on a course that plainly exists. Moved, an open task
            // instead meets the real reason it cannot go on yet: the course
            // has no profile until the new owner chooses one.
            Db::run('UPDATE tasks SET username = ? WHERE project_id = ?', [$to, $projectId]);

            $tags = 0;
            $created = 0;
            $linked = Db::rows(
                'SELECT DISTINCT t.id, t.name, t.value
                   FROM tag_links l JOIN tags t ON t.id = l.tag_id
                  WHERE l.project_id = ?',
                [$projectId]
            );
            $valueChanges = [];
            foreach ($linked as $tag) {
                $name = (string)$tag['name'];
                $value = (string)$tag['value'];
                $existing = Tags::byName($to, $name);
                if ($existing === null) {
                    $existing = Tags::create($to, $name, $value);
                    $created++;
                } elseif ((string)$existing['value'] !== $value) {
                    // Matching by name alone would quietly change what the tag
                    // SAYS. The value is part of the hash that decides whether a
                    // page is in sync with BookStack, so adopting the receiving
                    // library's value marks the whole course dirty and the next
                    // push rewrites the published tag. The link moves; what it
                    // meant is reported rather than silently replaced.
                    $valueChanges[] = $name . ': "' . $value . '" becomes "' . (string)$existing['value'] . '"';
                }
                $tags++;

                // OR IGNORE covers the case the unique index would reject: a
                // link the receiving tag already has on the same item.
                Db::run(
                    'UPDATE OR IGNORE tag_links SET tag_id = ? WHERE tag_id = ? AND project_id = ?',
                    [(int)$existing['id'], (int)$tag['id'], $projectId]
                );
                // Anything the update refused is a duplicate of a link that now
                // exists under the new tag, so the old row has no work left.
                Db::run('DELETE FROM tag_links WHERE tag_id = ? AND project_id = ?', [(int)$tag['id'], $projectId]);
            }

            return ['runs' => $runs, 'tags' => $tags, 'tags_created' => $created, 'value_changes' => $valueChanges];
        });

        $notes = [];
        if ($hadProfile) {
            $notes[] = 'The profile was cleared - it belonged to ' . $from . ', and a profile carries an API key. '
                . $to . ' has to choose one of their own before this course can generate anything.';
        }
        if ($taken !== $own) {
            $notes[] = 'What the profile had decided about the pages - ' . implode(', ', array_map(
                static fn(string $key): string => mb_strtolower((string)(Details::catalogue()['features'][$key]['label'] ?? Details::catalogue()['params'][$key]['label'] ?? $key)),
                array_keys(array_diff_key($decided['features'], $own['features']) + array_diff_key($decided['params'], $own['params']))
            )) . ' - now stands in the course itself, so that it goes on as it was.';
        }
        if ($moved['tags'] > 0) {
            $notes[] = Text::count($moved['tags'], 'tag was', 'tags were') . ' re-pointed at ' . $to . "'s library, "
                . $moved['tags_created'] . ' of which had to be created there.';
        }
        if ($moved['value_changes'] !== []) {
            $notes[] = 'These tags already existed in ' . $to . "'s library with a different value, so what they "
                . 'say on this course has changed and the pages carrying them are now out of sync with BookStack: '
                . implode('; ', $moved['value_changes']) . '.';
        }
        $books = array_values(array_filter(array_map(
            static fn(array $row): string => (string)$row['book_url'],
            Targets::all($projectId)
        )));
        if ($books !== []) {
            $notes[] = 'The course is published at ' . implode(' and ', $books) . '. '
                . (count($books) === 1 ? 'That book stays' : 'Those books stay') . ' as they are. Once ' . $to
                . ' gives the course a profile that has an instance with the same address, publishing carries on with '
                . (count($books) === 1 ? 'it' : 'them') . '.';
        }

        return [
            'from' => $from,
            'to' => $to,
            'runs' => $moved['runs'],
            'tags' => $moved['tags'],
            'tags_created' => $moved['tags_created'],
            'value_changes' => $moved['value_changes'],
            'cleared_profile' => $hadProfile,
            'notes' => $notes,
        ];
    }
}
