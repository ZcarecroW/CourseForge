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
use CourseForge\Domain\Details;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Tags;
use CourseForge\Domain\Transfers;
use CourseForge\Security\Users;
use CourseForge\Support\Db;
use CourseForge\Support\Text;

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

test('a page that gets another title keeps its part of the chapter plan', static function (): void {
    $project = oaCourse('oa-plan', "1. One\n   A.\n   1. Loops\n   2. Nested loops\n   3. What's `next`\n");
    $id = (int)$project['id'];
    $chapter = (int)Chapters::ordered($id)[0]['id'];
    $pages = Pages::outline($id);
    ChapterPlans::store($id, $chapter, "## Facts to teach from\n\n- X\n\n## Page: Nested loops\n- **Introduces:** y\n\n## Page: What’s next\n- z", 'client');
    $plan = static fn(): string => ChapterPlans::of(Chapters::require($id, $chapter));

    same(['Loops'], ChapterPlans::without($plan(), $pages), '"Loops" is not found inside "Nested loops", and an apostrophe does not count');
    Pages::update((int)$pages[1]['id'], ['title' => 'Loops in loops']);
    Pages::update((int)$pages[2]['id'], ['title' => 'And then?']);
    ok(str_contains($plan(), "## Page: Loops in loops\n- **Introduces:** y"), 'renamed, with what is under it');
    ok(str_contains($plan(), "## Page: And then?\n- z"), 'however the title was written');
    same(['Loops'], ChapterPlans::without($plan(), Pages::outline($id)), 'and still only the one is missing');
    same(false, ChapterPlans::isOutdated(Chapters::require($id, $chapter), Pages::outline($id)), 'a title makes no plan outdated');
});

test('a tag keeps what was said about it, and a name an outline can carry', static function (): void {
    $project = oaCourse('oa-tag', "1. One\n   A.\n   1. First\n   2. Second\n");
    $id = (int)$project['id'];
    $page = (int)Pages::outline($id)[0]['id'];
    $link = static fn(): array => array_values(Tags::resolved($id)['own']['project'][$id])[0];
    Tags::attach('oa-tag', $project, 'course', null, 'Level', 'basic', true);
    Tags::attach('oa-tag', $project, 'course', null, 'Level', 'advanced', null);
    same([true, 'advanced'], [(bool)$link()['inherit'], $link()['value']], 'attached again for its value it goes on inheriting');
    Tags::attach('oa-tag', $project, 'course', null, 'Level', 'advanced', false);
    same(false, (bool)$link()['inherit'], 'until somebody says otherwise');

    raises(static fn() => Tags::attach('oa-tag', $project, '', $page, 'Only here', '', null), 'the id of a page without the word "page"');
    raises(static fn() => Tags::create('oa-tag', 'Vue, React'), 'two tags in one');
    raises(static fn() => Tags::create('oa-tag', 'a {{b}}'), 'or with braces');
    same('vue', Tags::create('oa-tag', '#vue')['name'], 'a hashtag is the word');
    same('JavaScript (ES6)', Tags::create('oa-tag', 'JavaScript (ES6)')['name'], 'brackets inside a name belong to it');
});

test('a strict tag pool is kept, whatever the model writes', static function (): void {
    $project = Projects::create('oa-pool', 'Book', 'T', null);
    $id = (int)$project['id'];
    Projects::update('oa-pool', $id, ['auto_tags' => 1, 'tag_pool' => 'Vue, Testing', 'tag_pool_strict' => 1]);
    Projects::applyStructure(Projects::require('oa-pool', $id), "# Book\n\nB.\n\n1. One {{vue, Invented}}\n   A.\n   1. First {{TESTING, Mine}}\n");
    $names = Tags::autoNames($id);
    same([['Vue'], ['Testing']], [array_values($names['chapter'])[0], array_values($names['page'])[0]], 'only what is in it, as it is spelt there');
});

test('a course handed over goes on as its profile had decided', static function (): void {
    foreach (['oa-from', 'oa-to'] as $name) {
        Users::create($name, 'Some-Passw0rd-1', 'user', $name);
    }
    $profile = (int)Profiles::create('oa-from', 'p', array_replace(Profiles::defaults(), [
        'details' => ['features' => ['emojis' => 1], 'params' => [Details::LEVEL => 'thorough', 'min_length' => 700]],
    ]))['id'];
    $id = (int)oaCourse('oa-from', "1. One\n   A.\n   1. First\n")['id'];
    Projects::updateWithProfile('oa-from', $id, ['profile_id' => $profile]);
    Projects::patchDetails('oa-from', $id, [], ['min_length' => 900]);
    $of = static fn(string $owner): array => Details::resolve(...Projects::chain(Projects::require($owner, $id)));
    $before = $of('oa-from');

    $notes = implode(' ', Transfers::course($id, 'oa-to')['notes']);
    same($before, $of('oa-to'), 'level, lengths and elements are what they were');
    ok(str_contains($notes, 'quality level'), 'and the note says so: ' . $notes);
});

test('words are counted as words in scripts that write vowels as signs', static function (): void {
    same(4, Text::words('कंप्यूटेड प्रॉपर्टी का उपयोग'), 'Hindi');
    same(2, Text::words("cafe\u{301} re\u{301}sume\u{301}"), 'and letters made of two characters');
    same(3, Text::words("don't stop state-of-the-art"), 'as before');
});
