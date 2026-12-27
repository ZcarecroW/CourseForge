<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * What the review before 5.6.0 found in outlines: what is read out of one, and
 * what applying it does to the course that is already there.
 */

use CourseForge\Domain\ChapterPlans;
use CourseForge\Domain\Chapters;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Tags;
use CourseForge\Support\Db;

/** @return array<string,mixed> */
function oaCourse(string $owner, string $chapters, string $title = 'Book'): array
{
    $project = Projects::create($owner, $title, 'Topic', null);
    Projects::applyStructure($project, "# $title\n\nAbout it.\n\n" . $chapters);
    return Projects::require($owner, (int)$project['id']);
}

test('titles that lost part of a letter get it back when the installation is updated', static function (): void {
    $project = oaCourse('oa-mend', "1. Сервер\n   Глава.\n   1. Введение в сервер\n   2. התקנה\n   3. 第一\n   4. Всё\n");
    $id = (int)$project['id'];
    $pages = Pages::outline($id);
    $chapter = Chapters::ordered($id)[0];
    // As 5.5 stored them, and as a rename then wrote two of them into the outline.
    $cut = static fn(string $title): string => substr($title, 0, -1);
    Db::run('UPDATE chapters SET title = ? WHERE id = ?', [$cut('Сервер'), (int)$chapter['id']]);
    foreach (['Введение в сервер', 'התקנה', '第一'] as $i => $title) {
        Db::run('UPDATE pages SET title = ? WHERE id = ?', [$cut($title), (int)$pages[$i]['id']]);
    }
    Db::run('UPDATE projects SET structure_md = ? WHERE id = ?', [
        str_replace(["התקנה", "第一\n"], [$cut('התקנה'), $cut('第一') . "\n"], (string)$project['structure_md']), $id,
    ]);

    $pdo = (new ReflectionMethod(Db::class, 'pdo'))->invoke(null);
    (new ReflectionMethod(Db::class, 'mendTitles'))->invoke(null, $pdo);

    same(['Введение в сервер', 'התקנה', '第一', 'Всё'], array_column(Pages::outline($id), 'title'), 'the pages');
    same('Сервер', Chapters::ordered($id)[0]['title'], 'and the chapter');
    $outline = (string)Projects::require('oa-mend', $id)['structure_md'];
    ok(mb_check_encoding($outline, 'UTF-8'), 'the outline is text again');
    same([], Projects::pagesLosingContent(Projects::require('oa-mend', $id), $outline), 'and finds every page');
    $kept = array_column(Pages::outline($id), 'id');
    Projects::applyStructure(Projects::require('oa-mend', $id), $outline);
    same($kept, array_column(Pages::outline($id), 'id'), 'the same pages as before');
});

test('a chapter somebody renames in the outline keeps its plan and its place', static function (): void {
    $project = oaCourse('oa-rename', "1. Basics\n   A.\n   1. Install\n   2. Exercises\n2. Routing\n   B.\n   1. Routes\n   2. Params\n   3. Exercises\n");
    $id = (int)$project['id'];
    $routing = Chapters::ordered($id)[1];
    ChapterPlans::store($id, (int)$routing['id'], '## Facts', 'client');
    $exercise = (int)Pages::outline($id)[4]['id'];
    Pages::update($exercise, ['content' => 'Routing exercises.', 'status' => 'generated']);

    $result = Projects::applyStructure($project, "# Book\n\nAbout it.\n\n1. Basics\n   A.\n   1. Install\n   2. Exercises\n2. Forms\n   New.\n   1. Inputs\n   2. Exercises\n"
        . "3. Navigation\n   B.\n   1. Routes\n   2. Params\n   3. Exercises\n");
    $chapters = Chapters::ordered($id);
    same([(int)$routing['id'], 'Navigation'], [(int)$chapters[2]['id'], $chapters[2]['title']], 'the row is the same');
    ok(ChapterPlans::has($chapters[2]), 'and has its plan');
    $page = Pages::require($id, $exercise);
    same([(int)$chapters[2]['id'], 'Routing exercises.'], [(int)$page['chapter_id'], $page['content']], 'its exercises did not end up under the new chapter');
    same([], $result['lost_plans'], 'nothing was lost');

    $gone = Projects::applyStructure(Projects::require('oa-rename', $id), "# Book\n\nAbout it.\n\n1. Basics\n   A.\n   1. Install\n", true);
    same(['Navigation'], $gone['lost_plans'], 'and a plan that does go is named');
});

test('a page whose text is on its way is not deleted without a word', static function (): void {
    $project = oaCourse('oa-busy', "1. One\n   A.\n   1. First\n   2. Second\n");
    $id = (int)$project['id'];
    Pages::update((int)Pages::outline($id)[1]['id'], ['status' => 'queued']);
    $e = raises(static fn() => Projects::applyStructure($project, "# Book\n\nAbout it.\n\n1. One\n   A.\n   1. First\n"), 'an outline without it');
    same(['Second'], $e->extra()['at_risk'], 'it is named');
    same(2, count(Pages::outline($id)), 'and nothing happened');
});

test('a marker somebody writes into an outline is a tag, with AI tagging or without', static function (): void {
    $project = oaCourse('oa-tags', "1. One {{Basics}}\n   A.\n   1. First {{Vue, C#}}\n   2. Second\n");
    $id = (int)$project['id'];
    same(0, (int)$project['auto_tags'], 'AI tagging is off');
    $names = Tags::autoNames($id);
    same([['Basics'], ['C#', 'Vue']], [array_values($names['chapter'])[0], array_values($names['page'])[0]], 'the tags are there');

    Projects::resyncStructure('oa-tags', $id);
    $outline = (string)Projects::require('oa-tags', $id)['structure_md'];
    ok(str_contains($outline, 'First {{C#, Vue}}'), 'and stay in the outline when it is written anew');
    Projects::applyStructure(Projects::require('oa-tags', $id), (string)preg_replace('/ *\{\{[^}]*\}\}/', '', $outline));
    same($names, Tags::autoNames($id), 'an outline that does not speak of tags takes none away');
});
