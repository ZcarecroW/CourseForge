<?php
declare(strict_types=1);

/**
 * The outlines both parsers have to agree on.
 *
 *     php tools/outline-fixtures.php        rewrite tools/outline-fixtures.json from the PHP parser
 *     node tools/outline-test.mjs           check the browser parser against that file
 *     php tests/run.php outline-fixtures    check the PHP parser still writes the same file
 *
 * `Structure::parse()` decides what an outline means when it is applied, and
 * `assets/js/core/outline.js` shows that meaning in the browser while the
 * outline is being typed. Two parsers of one grammar drift unless something
 * holds them together, and this is it: the inputs below cover every shape the
 * PHP parser was written to survive, the JSON file holds what it makes of them,
 * and each side is tested against that file rather than against the other -
 * so a change to the grammar fails one test, is written into the file on
 * purpose, and then fails the other until it is ported.
 */

/** @return array<string,string> name => outline */
function outlineFixtures(): array
{
    $long = str_repeat('a very long title that goes on ', 8);

    return [
        'the strict shape' => "# Vue 3 from the ground up\n\nA course for developers who know JavaScript.\n\nIt starts with the reactivity system and ends with a deployed application.\n\n1. Getting started\n   What the learner can do after it: install the toolchain and run a project.\n\n   The second paragraph of the description.\n   1. Installing Node and the CLI\n   2. The project layout\n2. Reactivity\n   1. ref and reactive\n   2. computed and watch\n",
        'bullets and parentheses' => "# Title\n\n- First chapter\n   - Page one\n   - Page two\n- Second chapter\n   1) Page three\n",
        'bold titles and a heading strip' => "# **The Book**\n\n1. **Chapter one**\n   1. __Page one__\n   2. ## Page two\n",
        'tags inline and on their own lines' => "# Book {{Vue, Reactivity}}\n{{Tooling}}\n\n1. Chapter {{Setup}}\n   {{Beginner, setup}}\n   1. Page {{Node, node}}\n   {{CLI}}\n   2. Another page\n",
        'a description that starts like a list' => "# Book\n\n1. Chapter\n   \\1. Install the toolchain before you start, because every example assumes it is present and working.\n   \\- Not a page either.\n   1. Real page\n",
        'a numbered sentence is prose, a numbered title is a page' => "# Book\n\n1. Chapter\n   1. Install the toolchain before you start, because every example assumes it is present.\n   2. Reactive state with ref\n   3. {$long}\n",
        'the whole answer in a fence' => "```markdown\n# Fenced\n\nDescription.\n\n1. Chapter\n   1. Page\n```\n",
        'windows line endings and tabs' => "# Book\r\n\r\n1. Chapter\r\n\t1. Tabbed page\r\n\t2. Second\r\n",
        'an empty chapter title keeps the previous chapter open' => "# Book\n\n1. Real chapter\n   1. Page A\n2. ****\n   2. Page B\n",
        'a page before any chapter' => "# Book\n\n   1. Orphan page\n1. Chapter\n   1. Page\n",
        'no title line at all' => "1. Chapter\n   1. Page\n",
        'chapter description with a blank line and a marker line' => "# Book\n\n1. Chapter\n   First paragraph.\n\n   Second paragraph {{Tag}}\n   1. Page\n",
        'a chapter with no pages, then one with' => "# Book\n\n1. Empty chapter\n2. Full chapter\n   1. Page\n",
        'cjk prose is counted by character' => "# 本\n\n1. 章\n   1. これは十分に長い文章であり、タイトルではなく説明文として読まれるべきです。本当にそうです。\n   2. ページ\n",
        'dashes and colons after a title with tags' => "# Book\n\n1. Chapter - {{A}}\n   1. Page: {{B, C}}\n",
        'only a title and prose' => "# Book\n\nJust a description, nothing else.\n",
        'nothing at all' => "\n\n",
        'a scope under each page' => "# Book\n\n1. Reactivity\n   What the chapter leaves the reader able to do.\n   1. Reactive state with ref and reactive {{Vue}}\n      ref() and reactive(); when to use which; unwrapping in templates\n   2. Computed values\n      computed(); caching and dependencies;\n      writable computed\n",
        'concepts bulleted under a page are its scope, not pages' => "# Book\n\n1. Chapter\n   1. Page one\n      - first concept\n      - second concept {{Tag}}\n   2. Page two\n",
        'prose at the page indentation is still chapter description' => "# Book\n\n1. Chapter\n   1. Page one\n   A sentence written after the pages belongs to the chapter.\n   2. Page two\n      Its scope.\n",
        'a scope that starts like a list item survives escaping' => "# Book\n\n1. Chapter\n   1. Page\n      \\2. Steps of the build; the cache\n",
        'a title in another script keeps its last letter in front of a tag' => "# Курс {{Сеть}}\n\n1. Первый сервер – {{node}}\n   1. התקנה {{x}}\n   2. प्रॉपर्टी: {{x}}\n   3. 第一 {{x}}\n   4. みなさん {{x}}\n   5. Все {{x}}\n",
        'a question without spaces between its words is a title' => "# 课程\n\n1. 基础\n   1. 如何在 Vue 中使用响应式数据和计算属性?\n   2. Vue में रिएक्टिव डेटा का उपयोग कैसे करें?\n   3. ทำไมต้องใช้ตัวแปรในการเขียนโปรแกรม?\n",
        'an answer that talks around its fence' => "Here is the outline you asked for:\n\n```markdown\n# Fenced\n\nDescription.\n\n1. Chapter\n   Its goal.\n   1. Page\n```\n\nLet me know if you want changes.\n",
        'a description that shows code is not a fence around the outline' => "# Book\n\nYou start with this:\n\n```\n1. npm install\n```\n\n1. Chapter\n   1. Page\n",
        'bold with its marker behind it' => "# **The Book** {{Vue}}\n\n1. **Reactivity** {{Core}}\n   1. **What is the difference between computed and watch and when do you use which one?** {{Vue}}\n   2. **Bold** and **brave**\n   3. ***Both***\n",
        'names that look like markup' => "# Python\n\n1. Classes\n   1. __init__\n   2. #define and #include\n   3. ## __Getting started__\n   4. *args and **kwargs\n",
        'a byte order mark' => "\u{FEFF}# Book\n\n1. Chapter\n   1. Page\n",
        'template syntax in a scope or a description is text' => "# Book\n\nHow to write {{ name }}\n\n1. Chapter\n   Ends with {{ msg }}\n   1. Interpolation\n      Text with {{ msg }}\n   2. Escaped\n      Binding \\{{value}}\n",
        'tags that carry signs of their own' => "# Book\n\n1. Chapter {{C#, F#, JavaScript (ES6), (Basics), #hash}}\n   1. Page {{前端，框架、组件}}\n",
        'numbers in another script are numbers' => "# كتاب\n\n١. الفصل الأول\n   ١. الصفحة الأولى\n      نطاقها\n   ٢. الصفحة الثانية\n२. दूसरा अध्याय\n   १) पन्ना {{टैग}}\n",
        'an indentation of spaces that do not break' => "# Book\n\n1. Chapter\n\u{00A0}\u{00A0}\u{00A0}Its goal.\u{00A0}\n\u{00A0}\u{00A0}\u{00A0}1. Page one\n\u{00A0} \u{00A0} \u{00A0} its scope\n\u{202F}\u{202F}\u{202F}2. Page\u{00A0}two !\n",
        'a title that ends in a dash keeps it' => "# Book\n\n1. Chapter\n   1. Blood type A-\n      {{Medicine}}\n      What it can receive.\n   2. Intro:\n",
    ];
}

/**
 * Courses and the outlines applied to them, for the other half both sides have
 * to agree on: which stored chapter and page each entry is.
 *
 * @return array<string,array{stored:array<string,string[]>|array<int,array{0:string,1:string[]}>,outline:string}>
 */
function outlineMatches(): array
{
    $outline = static function (array $chapters): string {
        $out = "# Book\n\n";
        foreach (array_values($chapters) as $ci => [$title, $pages]) {
            $out .= ($ci + 1) . ". {$title}\n";
            foreach ($pages as $pi => $page) {
                $out .= '   ' . ($pi + 1) . ". {$page}\n";
            }
        }
        return $out;
    };
    $vue = [['Basics', ['Install', 'First app', 'Exercises']], ['Routing', ['Routes', 'Params', 'Exercises']], ['State', ['Pinia', 'Exercises']]];

    return [
        'nothing changed' => ['stored' => $vue, 'outline' => $outline($vue)],
        'a chapter renamed keeps its row' => ['stored' => $vue, 'outline' => $outline([$vue[0], ['Navigation', $vue[1][1]], $vue[2]])],
        'a chapter renamed and another put before it' => ['stored' => $vue, 'outline' => $outline([$vue[0], ['Forms', ['Inputs', 'Exercises']], ['Navigation', $vue[1][1]], $vue[2]])],
        'a new chapter with one page of the same name takes no row' => ['stored' => $vue, 'outline' => $outline([$vue[0], ['Forms', ['Inputs', 'Validation', 'Exercises']], $vue[2]])],
        'two chapters renamed at once' => ['stored' => $vue, 'outline' => $outline([['Start', $vue[0][1]], ['Navigation', $vue[1][1]], $vue[2]])],
        'a page moved to another chapter' => ['stored' => $vue, 'outline' => $outline([['Basics', ['Install', 'Exercises']], ['Routing', ['Routes', 'Params', 'First app', 'Exercises']], $vue[2]])],
        'the same title twice, in order' => ['stored' => [['Exercises', ['One']], ['Exercises', ['Two']]], 'outline' => $outline([['Exercises', ['One']], ['Exercises', ['Two', 'Three']]])],
        'other quotes, dashes and capitals' => ['stored' => [['It’s here – now', ['The “first” step…', 'Don’t']]], 'outline' => $outline([["it's here - now", ['The "first" step...', "Don't"]]])],
        'everything replaced' => ['stored' => $vue, 'outline' => $outline([['Cooking', ['Knives', 'Heat']]])],
    ];
}

/**
 * The stored rows of one of those courses, numbered in order.
 *
 * @param array<int,array{0:string,1:string[]}> $stored
 * @return array{0:array<int,array{id:int,title:string}>,1:array<int,array{id:int,title:string,chapter_id:int}>}
 */
function outlineRows(array $stored): array
{
    $chapters = [];
    $pages = [];
    foreach ($stored as $ci => [$title, $titles]) {
        $chapters[] = ['id' => $ci + 1, 'title' => $title];
        foreach ($titles as $page) {
            $pages[] = ['id' => 100 + count($pages), 'title' => $page, 'chapter_id' => $ci + 1];
        }
    }
    return [$chapters, $pages];
}

/**
 * What the PHP side makes of one of them, by id.
 *
 * @param array{stored:array<int,array{0:string,1:string[]}>,outline:string} $case
 * @return array<string,mixed>
 */
function outlineMatched(array $case): array
{
    $id = static fn(?array $row): ?int => $row === null ? null : (int)$row['id'];
    [$chapters, $pages] = outlineRows($case['stored']);
    $match = \CourseForge\Domain\Structure::match(\CourseForge\Domain\Structure::parse($case['outline'])['chapters'], $chapters, $pages);
    return [
        'chapters' => array_map($id, $match['chapters']),
        'pages' => array_map(static fn(array $rows): array => array_map($id, $rows), $match['pages']),
        'removed_chapters' => array_map($id, $match['removed_chapters']),
        'removed_pages' => array_map($id, $match['removed_pages']),
    ];
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === realpath(__FILE__)) {
    require __DIR__ . '/../src/bootstrap.php';

    $out = [];
    foreach (outlineFixtures() as $name => $markdown) {
        $out[] = ['name' => $name, 'markdown' => $markdown, 'expected' => \CourseForge\Domain\Structure::parse($markdown)];
    }
    $json = json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    file_put_contents(__DIR__ . '/outline-fixtures.json', $json . "\n");
    echo count($out) . " fixtures written to tools/outline-fixtures.json\n";

    $matches = [];
    foreach (outlineMatches() as $name => $case) {
        $matches[] = ['name' => $name] + $case + ['expected' => outlineMatched($case)];
    }
    file_put_contents(__DIR__ . '/outline-matches.json', json_encode($matches, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    echo count($matches) . " matches written to tools/outline-matches.json\n";
}
