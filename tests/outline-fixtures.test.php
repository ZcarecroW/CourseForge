<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * The PHP outline parser still agrees with tools/outline-fixtures.json.
 *
 * That file is what the browser parser is tested against (tools/outline-test.mjs),
 * so a change to Structure::parse() that is not written into it would leave the
 * Structure tab previewing an apply the server no longer performs. This fails
 * first; `php tools/outline-fixtures.php` rewrites the file on purpose; then the
 * Node side fails until the change is ported.
 */

use CourseForge\Domain\Structure;
use CourseForge\Support\Text;

require_once CF_ROOT . '/tools/outline-fixtures.php';

test('every fixture the browser parser is checked against is still what the PHP parser says', static function (): void {
    $file = CF_ROOT . '/tools/outline-fixtures.json';
    ok(is_file($file), 'tools/outline-fixtures.json exists - run php tools/outline-fixtures.php');
    $stored = json_decode((string)file_get_contents($file), true);
    ok(is_array($stored) && $stored !== [], 'and holds fixtures');

    $byName = [];
    foreach ($stored as $entry) {
        $byName[(string)$entry['name']] = $entry;
    }
    foreach (outlineFixtures() as $name => $markdown) {
        ok(isset($byName[$name]), 'the file knows the fixture "' . $name . '" - run php tools/outline-fixtures.php');
        same($markdown, (string)$byName[$name]['markdown'], 'the input of "' . $name . '" is what the file holds');
        same($byName[$name]['expected'], Structure::parse($markdown), 'and the parser still reads "' . $name . '" the same way');
    }
    same(count(outlineFixtures()), count($stored), 'and the file holds nothing else');
});

test('and so is which stored chapter and page an outline means', static function (): void {
    $stored = json_decode((string)file_get_contents(CF_ROOT . '/tools/outline-matches.json'), true);
    $byName = array_column(is_array($stored) ? $stored : [], null, 'name');
    foreach (outlineMatches() as $name => $case) {
        ok(isset($byName[$name]), 'the file knows "' . $name . '" - run php tools/outline-fixtures.php');
        same([$case['stored'], $case['outline']], [$byName[$name]['stored'], $byName[$name]['outline']], 'the course and the outline of "' . $name . '"');
        same($byName[$name]['expected'], outlineMatched($case), 'and "' . $name . '" is matched the same way');
    }
    same(count(outlineMatches()), count($byName), 'and the file holds nothing else');
});

test('writing an outline and reading it back changes no title', static function (): void {
    $titles = ['Первый сервер', 'התקנה', 'प्रॉपर्टी', '第一', 'Blood type A-', 'Intro:', '__init__', '#define', '**a** and **b**', 'C# – part one:',
        'Was ist der Unterschied zwischen computed und watch und wann nutzt man welches?', '如何在 Vue 中使用响应式数据和计算属性?',
        'これは十分に長い文章であり、タイトルではなく説明文として読まれるべきです。', 'It’s “here” – now…', '100% of {{ it }} x', '\\## odd'];
    foreach ($titles as $title) {
        $title = Structure::canonicalTitle($title);
        ok(mb_check_encoding($title, 'UTF-8'), 'text stays text');
        same($title, Structure::canonicalTitle($title), 'canonical is canonical: ' . $title);
        foreach ([[], ['Tag', 'C#']] as $tags) {
            $read = Structure::parse(Structure::toMarkdown('B', 'D.', [['title' => $title, 'description' => '', 'tags' => $tags,
                'pages' => [['title' => $title, 'tags' => $tags, 'scope' => 'What it is about.']]]]))['chapters'];
            same([$title, $title, $tags, $tags, 'What it is about.'],
                [$read[0]['title'], $read[0]['pages'][0]['title'], $read[0]['tags'], $read[0]['pages'][0]['tags'], $read[0]['pages'][0]['scope']],
                'as a chapter and as a page' . ($tags === [] ? '' : ', with tags') . ': ' . $title);
        }
    }
});

test('the words of a text are counted the way the editor counts them', static function (): void {
    $counts = json_decode((string)file_get_contents(CF_ROOT . '/tools/word-counts.json'), true);
    ok(is_array($counts) && count($counts) > 5, 'tools/word-counts.json holds the texts both sides are asked about');
    foreach ($counts as [$text, $count]) {
        same($count, Text::words($text), 'words in "' . $text . '"');
    }
});
