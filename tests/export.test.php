<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * A course as Markdown files.
 *
 * What can go wrong here goes wrong quietly: a heading one level off, a price
 * that turns into a formula, a link that leads to the page next to the right
 * one, a file Typora refuses because of one more kilobyte. So each promise the
 * export makes is held to the text that comes out, for every program there is.
 */

use CourseForge\Domain\Projects;
use CourseForge\Domain\Tags;
use CourseForge\Export\CourseExport;
use CourseForge\Export\PageText;
use CourseForge\Export\Readers;
use CourseForge\Mcp\Tools;
use CourseForge\Security\Actor;
use CourseForge\Support\Db;
use CourseForge\Support\Response;

/**
 * @param array<int,array{0:string,1:string,2:array<string,string>}> $chapters title, description, page title => text
 * @return array<string,mixed>
 */
function exportCourse(array $chapters, string $title = 'Vue', string $description = '', string $owner = 'exporter'): array
{
    $project = Projects::create($owner, $title, 'x', null);
    $id = (int)$project['id'];
    Projects::update($owner, $id, ['book_title' => $title, 'book_desc' => $description]);
    foreach ($chapters as $c => [$name, $about, $pages]) {
        Db::run('INSERT INTO chapters (project_id, idx, title, description) VALUES (?,?,?,?)', [$id, $c, $name, $about]);
        $chapter = Db::lastId();
        $p = 0;
        foreach ($pages as $page => $text) {
            Db::run(
                'INSERT INTO pages (project_id, chapter_id, idx, title, content, status, updated_at) VALUES (?,?,?,?,?,?,?)',
                [$id, $chapter, $p++, rtrim($page), $text, $text === '' ? 'pending' : 'generated', time()]
            );
        }
    }
    return Projects::require($owner, $id);
}

/**
 * Every file of an export, by its folder and name.
 *
 * @param array<string,mixed> $project
 * @param array<string,mixed> $options
 * @return array<string,string>
 */
function exported(array $project, array $options): array
{
    $export = new CourseExport($project, Readers::options($options));
    $files = [];
    foreach ($export->plan()['files'] as $i => $file) {
        $text = $export->file($i)['text'];
        same($file['bytes'], strlen($text), 'the plan says how large ' . $file['name'] . ' is');
        $files[($file['folder'] === '' ? '' : $file['folder'] . '/') . $file['name']] = $text;
    }
    return $files;
}

/** Every heading of a text outside code, as "level title". @return string[] */
function headingsOf(string $markdown): array
{
    $out = [];
    $fence = false;
    foreach (explode("\n", $markdown) as $line) {
        if (preg_match('/^\s*(```|~~~)/', $line) === 1) {
            $fence = !$fence;
        } elseif (!$fence && preg_match('/^(#{1,6}) (.*)$/', $line, $m) === 1) {
            $out[] = strlen($m[1]) . ' ' . $m[2];
        }
    }
    return $out;
}

const EXPORT_PAGE = "Erster Satz.\n\n## Abschnitt\n\n### Unterpunkt\n\n#### Noch einer\n\n##### Zu tief\n\nEnde.";

/* --------------------------------------------------------------- headings */

test('in one file the course is level one, a chapter two, a page three and its sections four to six', static function (): void {
    $files = exported(exportCourse([['Kapitel', '', ['Seite' => EXPORT_PAGE]]], 'Kurs'), ['reader' => 'one']);
    same(['Kurs.md'], array_keys($files), 'one file, named after the course');
    same(
        ['1 Kurs', '2 Kapitel', '3 Seite', '4 Abschnitt', '5 Unterpunkt', '6 Noch einer'],
        headingsOf($files['Kurs.md']),
        'the levels'
    );
    ok(str_contains($files['Kurs.md'], "\n\n**Zu tief**\n\nEnde."), 'and what would be level seven is a line in bold');
});

test('a file of its own starts at level one, whatever it holds', static function (): void {
    $project = exportCourse([['Kapitel', '', ['Seite' => EXPORT_PAGE]]], 'Kurs');
    $files = exported($project, ['reader' => 'typora']);
    same(['1 Kapitel', '2 Seite', '3 Abschnitt', '4 Unterpunkt', '5 Noch einer', '6 Zu tief'], headingsOf($files['01 Kapitel.md']), 'a chapter');
    $files = exported($project, ['reader' => 'obsidian']);
    same(['1 Seite', '2 Abschnitt', '3 Unterpunkt', '4 Noch einer', '5 Zu tief'], headingsOf($files['01 Kapitel/01 Seite.md']), 'a page');
});

test('headings are found wherever they stand, and nothing else is taken for one', static function (): void {
    $below = static fn(string $text, int $level = 3): string => PageText::below($text, $level)['text'];
    same("#### Titel\n\nText", $below("Titel\n---\n\nText"), 'one underlined with hyphens');
    same('#### Eine Zeile und noch eine', $below("Eine Zeile\nund noch eine\n==="), 'one of two lines');
    same("- Punkt\n---", $below("- Punkt\n---"), 'a rule below a list is a rule');
    same("Text\n\n---\n\nText", $below("Text\n\n---\n\nText"), 'and so is one on its own');
    same("> Zitat\n---\nText", $below("> Zitat\n---\nText"), 'and one below a quotation');
    same("> #### Titel\n> Text", $below("> Titel\n> ---\n> Text"), 'while inside of it the line is an underline');
    same("| a |\n| --- |\n| b |", $below("| a |\n| --- |\n| b |"), 'a table is no heading');
    same('#### Titel', $below('## Titel ##'), 'closing hashes go');
    same('#### Über C#', $below('## Über C#'), 'the one that belongs to the name stays');
    same('> #### Zitat', $below('> ## Zitat'), 'one in a quotation');
    same('#### Von Hand', $below('# Von Hand'), 'a level one in the text is a section');
    same('#hashtag', $below('#hashtag'), 'no space, no heading');
    foreach (["```bash\n# Kommentar\n```", "~~~\n## x\n~~~", "1. Schritt\n\n   ```sh\n   # x\n   ```", "> ```\n> # x\n> ```", "    # eingerückt", "- a\n\n      ## tief\n"] as $code) {
        same($code, $below($code), 'code stays as it is: ' . json_encode($code));
    }
    same("````md\n```js\n# x\n```\n````\n\n#### Echt", $below("````md\n```js\n# x\n```\n````\n\n## Echt"), 'a fence inside a longer one');
});

test('a heading too deep stands on its own as a line in bold', static function (): void {
    $below = PageText::below("Text\n##### **Tief** hier\nweiter", 3);
    same("Text\n\n**Tief hier**\n\nweiter", $below['text'], 'with room around it');
    same(1, $below['bold'], 'and it is counted');
    same([], $below['headings'], 'as no heading');
});

test('a code block one page leaves open does not swallow the next', static function (): void {
    $files = exported(exportCourse([['K', '', ['A' => "Text\n\n```js\nlet a;", 'B' => 'Zwei']]]), ['reader' => 'typora']);
    ok(str_contains($files['01 K.md'], "let a;\n```\n\n## B\n"), 'it is closed where its page ends');
    same("> ~~~\n> x\n> ~~~", PageText::below("> ~~~\n> x", 2)['text'], 'in a quotation as well');
});

/* --------------------------------------------------------------- formulas */

test('formulas come in dollar signs, and a price is no formula', static function (): void {
    $of = PageText::formulas(...);
    same('Es gilt $x^2$ für \$50.', $of('Es gilt \( x^2 \) für $50.'), 'both in one sentence');
    same('Schon \$5 geschrieben', $of('Schon \$5 geschrieben'), 'one already escaped');
    same("\$\$\nE = mc^2\n\$\$", $of("\$\$\nE = mc^2\n\$\$"), 'a block stays');
    same("\$\$\nE = mc^2\n\$\$", $of('$$ E = mc^2 $$'), 'one on a single line gets three');
    same("   \$\$\n   a\n   \$\$", $of('   $$a$$'), 'where it stands in a list');
    same("```latex\n\$\$ a \$\$\n```", $of("```latex\n\$\$ a \$\$\n```"), 'but not in code');
    same('`x` $$a$$', $of('`x` $$a$$'), 'nor behind something else on the line');
    same('`$a` und `\(b\)`', $of('`$a` und `\(b\)`'), 'code stays');
    same("```sh\necho \$HOME \\(x\\)\n```", $of("```sh\necho \$HOME \\(x\\)\n```"), 'a block of it too');
    same('[x](https://a.b/?q=$c) https://a.b/$d', $of('[x](https://a.b/?q=$c) https://a.b/$d'), 'and an address');
    same("Erst \\(\n\ndann \\)", $of("Erst \\(\n\ndann \\)"), 'a formula ends with its paragraph');
});

/* ------------------------------------------------------------------ links */

test('a cross reference leads to where its target ended up, in every kind of export', static function (): void {
    $project = exportCourse([
        ['Erstes', '', ['Anfang' => 'Weiter mit (🔗 Übungen (Teil 2)) und (🔗 Zweites).', 'Übungen (Teil 2)' => 'Zurück zu (🔗 Anfang).']],
        ['Zweites', '', ['Was ist `ref()`?' => 'Siehe (🔗 Anfang), (🔗 Fehlt noch), (🔗 Gibt es nicht).', 'Fehlt noch' => '']],
    ]);
    $one = exported($project, ['reader' => 'one'])['Vue.md'];
    ok(str_contains($one, 'Weiter mit ([🔗 Übungen (Teil 2)](#übungen-teil-2)) und ([🔗 Zweites](#zweites)).'), 'within one file');
    ok(str_contains($one, 'Siehe ([🔗 Anfang](#anfang)), (Fehlt noch), (Gibt es nicht).'), 'and one that is not there is plain text');

    $chapters = exported($project, ['reader' => 'github']);
    same(['README.md', '01 Erstes.md', '02 Zweites.md'], array_keys($chapters), 'the files for GitHub');
    ok(str_contains($chapters['01 Erstes.md'], '([🔗 Übungen (Teil 2)](#übungen-teil-2)) und ([🔗 Zweites](02%20Zweites.md))'), 'to a page in the same file, to another chapter');
    ok(str_contains($chapters['02 Zweites.md'], '([🔗 Anfang](01%20Erstes.md#anfang))'), 'to a page in another file');
    ok(str_contains($chapters['README.md'], '  - [Was ist `ref()`?](02%20Zweites.md#was-ist-ref)'), 'and from the contents');

    $pages = exported($project, ['reader' => 'obsidian']);
    ok(str_contains($pages['01 Erstes/01 Anfang.md'], '(02%20Übungen%20%28Teil%202%29.md)) und ([🔗 Zweites](../02%20Zweites/01%20Was%20ist%20ref%28%29.md))'), 'to a file next door and in another folder');
});

test('Obsidian is told the words of a heading, because it knows no anchors', static function (): void {
    $project = exportCourse([['Eins', '', ['A' => 'Zu (🔗 Was ist C#? (Teil 1)).']], ['Zwei', '', ['Was ist C#? (Teil 1)' => 'x']]]);
    $text = exported($project, ['reader' => 'obsidian', 'split' => 'chapters'])['01 Eins.md'];
    ok(str_contains($text, '](02%20Zwei.md#Was%20ist%20C%20?%20%28Teil%201%29))'), $text);
});

test('of two headings with one name, the second is meant when it is the page', static function (): void {
    $project = exportCourse([['K', '', ['A' => "Siehe (🔗 Übungen).\n\n## Übungen\n\nx", 'Übungen' => 'y', 'B' => 'Auch (🔗 Übungen).']]]);
    foreach (['github' => '1', 'typora' => '2'] as $reader => $second) {
        $text = exported($project, ['reader' => $reader])['01 K.md'];
        same(2, substr_count($text, '](#übungen-' . $second . ')'), 'both references go to the page, the way ' . $reader . ' counts');
    }
});

test('every link of an export has a target', static function (): void {
    $pages = [];
    foreach (range(1, 12) as $i) {
        $pages['Seite ' . $i . ($i % 3 ? '' : ' & (mehr) – C#')] = "Siehe (🔗 Seite " . ($i % 12 + 1) . ") und (🔗 Übungen).\n\n## Übungen\n\n" . str_repeat("Wörter und noch mehr davon.\n\n", 150);
    }
    $project = exportCourse([['Grün & blau', 'Text', $pages], ['Übungen', 'Text', ['Übungen' => 'x', 'Letzte' => 'Zu (🔗 Grün & blau).']]], 'Kurs?');
    foreach ([['reader' => 'one'], ['reader' => 'typora', 'max_kb' => 12], ['reader' => 'github', 'numbers' => true], ['reader' => 'obsidian'], ['reader' => 'notion', 'max_kb' => 10]] as $options) {
        $files = exported($project, $options);
        $links = 0;
        foreach ($files as $path => $text) {
            preg_match_all('/\]\(([^)\s]*)\)/', $text, $m);
            foreach ($m[1] as $address) {
                [$to, $anchor] = explode('#', rawurldecode($address) . '#');
                $parts = $to === '' ? [] : explode('/', (str_contains($path, '/') ? dirname($path) . '/' : '') . $to);
                for ($i = 0; ($up = array_search('..', $parts, true)) !== false && $i < 5; $i++) {
                    array_splice($parts, (int)$up - 1, 2);
                }
                $target = $to === '' ? $path : implode('/', $parts);
                ok(isset($files[$target]), $address . ' in ' . $path . ' leads to a file (' . $target . ')');
                if ($anchor !== '') {
                    $seen = [];
                    $times = [];
                    foreach (headingsOf($files[$target]) as $heading) {
                        $slug = PageText::anchor(PageText::plain(substr($heading, 2)));
                        $n = $times[$slug] = ($times[$slug] ?? 0) + 1;
                        $seen[$n === 1 ? $slug : $slug . '-' . ($options['reader'] === 'typora' ? $n : $n - 1)] = true;
                    }
                    ok(isset($seen[$anchor]), $address . ' in ' . $path . ' leads to a heading');
                }
                $links++;
            }
        }
        ok($links >= 24, 'there were links to look at: ' . $links);
    }
});

test('two pages with a [1] each keep their own', static function (): void {
    $project = exportCourse([['K', '', [
        'A' => "Nach [Quelle][1] und [2], siehe[^1].\n\n[1]: https://a.example\n[2]: https://a2.example\n[^1]: Note A",
        'B' => "Nach [Quelle][1], [Eins][], `[1]`[^1].\n\n[1]: https://b.example\n[eins]: https://b1.example \"Titel\"\n[^1]: Note B\n\n- [ ] offen\n\nLaut [1]: ja.\n[Hinweis]: Das ist ein Satz.",
    ]]]);
    $text = exported($project, ['reader' => 'typora'])['01 K.md'];
    foreach (['[Quelle][1-1-1] und [2][2-1-1], siehe[^1-1-1].', '[1-1-1]: https://a.example', '[^1-1-1]: Note A',
        '[Quelle][1-1-2], [Eins][Eins-1-2], `[1]`[^1-2-1].', '[eins-1-2]: https://b1.example "Titel"', '- [ ] offen',
        'Laut [1][1-1-2]: ja.', '[Hinweis]: Das ist ein Satz.'] as $part) {
        ok(str_contains($text, $part), $part);
    }
    $alone = exported($project, ['reader' => 'obsidian'])['01 K/01 A.md'];
    ok(str_contains($alone, '[Quelle][1]'), 'in a file of its own nothing needs another name');
});

/* ------------------------------------------------------------------- size */

test('no file is larger than asked for, and no page is cut that did not have to be', static function (): void {
    $pages = [];
    foreach (range(1, 9) as $i) {
        $pages['Seite ' . $i] = str_repeat("Ein Absatz mit etwas Text darin.\n\n", 100 + 40 * ($i % 4));
    }
    $project = exportCourse([['Groß', 'Kurz', $pages], ['Klein', '', ['Eine' => 'Text']]]);
    foreach ([12, 20, 33, 90] as $kb) {
        $files = exported($project, ['reader' => 'other', 'max_kb' => $kb]);
        foreach ($files as $name => $text) {
            ok(strlen($text) <= $kb * 1000, $name . ' has ' . strlen($text) . ' of ' . $kb . ' KB');
        }
        $all = implode('', $files);
        foreach (array_keys($pages) as $page) {
            same(1, substr_count($all, "\n## " . $page . "\n"), $page . ' is there once and whole at ' . $kb . ' KB');
        }
        ok(isset($files['02 Klein.md']), 'a small chapter keeps its file');
    }
});

test('a divided chapter comes in parts of about the same size, each with the title', static function (): void {
    $pages = [];
    foreach (range(1, 10) as $i) {
        $pages['Seite ' . $i] = str_repeat('Wort ', 1000);
    }
    $files = exported(exportCourse([['Lang', '', $pages]]), ['reader' => 'other', 'max_kb' => 42]);
    same(['00 Vue.md', '01-1 Lang.md', '01-2 Lang.md'], array_keys($files), 'two parts');
    ok(str_starts_with($files['01-1 Lang.md'], "# Lang (1/2)\n") && str_starts_with($files['01-2 Lang.md'], "# Lang (2/2)\n"), 'which say so');
    ok(abs(strlen($files['01-1 Lang.md']) - strlen($files['01-2 Lang.md'])) < 6000, 'five pages each, not eight and two');
});

test('a page over the limit is cut between its sections, never inside a block', static function (): void {
    $code = "```js\n" . str_repeat("// eine Zeile\n\n", 200) . "```";
    $list = implode("\n\n", array_map(static fn(int $i): string => $i . '. Punkt ' . str_repeat('x ', 60) . "\n\n   weiter", range(1, 9)));
    $text = "Anfang\n\n## Eins\n\n" . str_repeat('Wort ', 900) . "\n\n" . $code . "\n\n## Zwei\n\n" . $list . "\n\n## Drei\n\n" . str_repeat("Absatz.\n\n", 700);
    $project = exportCourse([['K', '', ['Riese' => $text, 'Zwerg' => 'Klein']]]);
    $files = exported($project, ['reader' => 'other', 'max_kb' => 10]);
    ok(count($files) >= 3, 'it takes several files');
    foreach ($files as $name => $part) {
        ok(strlen($part) <= 10000, $name . ' has ' . strlen($part));
        same(0, substr_count($part, '```') % 2, $name . ' has no half code block');
    }
    $whole = implode("\n", $files);
    ok(str_contains($whole, $code) && str_contains($whole, $list), 'the code and the list are whole');
    ok(preg_match('/^## Riese \(1\/\d\)$/m', $whole) === 1, 'the pieces say which they are');
    ok(preg_match('/^### (?:Eins|Zwei|Drei)\n\z/m', $files['01-1 K.md']) !== 1, 'no heading is left behind without its text');
    same(1, substr_count($whole, "\n## Zwerg\n"), 'and the next page is whole');

    $single = exported($project, ['reader' => 'obsidian', 'max_kb' => 10]);
    ok(isset($single['01 K/01-1 Riese.md'], $single['01 K/02 Zwerg.md']), 'as files of their own too: ' . implode(', ', array_keys($single)));
    ok(str_contains($single['01 K/01-2 Riese.md'], '# Riese (2/'), 'with the title over each');
});

test('a long introduction does not push a file over the limit', static function (): void {
    $project = exportCourse([['K', str_repeat('Einleitung. ', 400), ['A' => str_repeat('Wort ', 1500), 'B' => 'y']]]);
    $plan = (new CourseExport($project, Readers::options(['reader' => 'other', 'max_kb' => 10])))->plan();
    same([false, false, false], array_column($plan['files'], 'too_large'), 'it has a file of its own then');
    same([0, 0, 2], array_column($plan['files'], 'pages'), 'and the pages follow');
});

test('long names in many links are counted before a file is full', static function (): void {
    $pages = [];
    foreach (range(1, 12) as $i) {
        $title = 'Очень длинное название страницы с множеством слов и номером ' . $i;
        $pages[$title] = str_repeat('(🔗 Очень длинное название страницы с множеством слов и номером ' . ($i % 12 + 1) . ") слово.\n\n", 12);
    }
    foreach (['chapters', 'pages'] as $split) {
        foreach (exported(exportCourse([['Глава с очень длинным названием, которое не помещается', '', $pages]]), ['reader' => 'other', 'max_kb' => 12, 'split' => $split, 'contents' => false]) as $name => $text) {
            ok(strlen($text) <= 12000, $name . ' has ' . strlen($text));
        }
    }
});

test('one block that is too large by itself stays whole, and the plan says so', static function (): void {
    $project = exportCourse([['K', '', ['A' => 'x', 'B' => "```\n" . str_repeat("zeile\n", 4000) . "```", 'C' => 'y']]]);
    $plan = (new CourseExport($project, Readers::options(['reader' => 'other', 'max_kb' => 10])))->plan();
    same([false, false, true, false], array_column($plan['files'], 'too_large'), 'the one file it is in');
});

test('for Typora, formulas and code count for more than their letters', static function (): void {
    $text = static fn(string $what): array => ['K', '', array_combine(
        array_map(static fn(int $i): string => 'Seite ' . $i, range(1, 10)),
        array_fill(0, 10, str_repeat($what . str_repeat(' Wort', 100) . "\n\n", 40))
    )];
    $plain = exportCourse([$text('')]);
    $maths = exportCourse([$text('\(x\) und \(y\)')]);
    same(2, count(exported($plain, ['reader' => 'typora'])), 'two hundred kilobytes of text are one file');
    ok(count(exported($maths, ['reader' => 'typora'])) > 2, 'with eight hundred formulas they are not');
    same(2, count(exported($maths, ['reader' => 'other', 'max_kb' => 300])), 'where a size was asked for, the size counts');
});

/* ---------------------------------------------------------------- the rest */

test('contents, descriptions and numbers can each be switched', static function (): void {
    $project = exportCourse([['Leer', 'Nichts', ['Offen' => '']], ['Kapitel', "Vec<T> für \$5.\n\nZweiter Absatz.", ['Offen 2' => '', 'Seite' => 'Text']]], 'Kurs', 'Worum es geht');
    $on = exported($project, ['reader' => 'one', 'numbers' => true])['Kurs.md'];
    same(['1 Kurs', '2 2 Kapitel', '3 2.2 Seite'], headingsOf($on), 'numbers are those of the outline, whatever is not written yet');
    ok(str_contains($on, "# Kurs\n\nWorum es geht\n\n- [2 Kapitel](#2-kapitel)\n  - [2.2 Seite](#22-seite)\n\n## 2 Kapitel\n\nVec\\<T> für \\\$5.\n\nZweiter Absatz.\n\n### 2.2 Seite\n\nText\n"), 'the whole of it');
    $off = exported($project, ['reader' => 'one', 'contents' => false, 'intros' => false])['Kurs.md'];
    same("# Kurs\n\n## Kapitel\n\n### Seite\n\nText\n", $off, 'and without');

    $files = exported($project, ['reader' => 'typora', 'contents' => false, 'intros' => false]);
    same(['00 Kurs.md' => "# Kurs\n", '02 Kapitel.md' => "# Kapitel\n\n## Seite\n\nText\n"], $files, 'as files');
    $plan = (new CourseExport($project, Readers::options([])))->plan();
    same([2, 1, 'Kurs.zip'], [$plan['missing'], $plan['pages'], $plan['name']], 'what is missing is said');
});

test('titles stay what they are, in Markdown and as file names', static function (): void {
    same('\_\_init\_\_ und snake_case, \*x\*, Vec\<T>, a < b, \$5, `$x*`, C#', PageText::title('__init__ und snake_case, *x*, Vec<T>, a < b, $5, `$x*`, C#'), 'escaped where it matters');
    same('Der Rest \#', PageText::title('Der Rest #'), 'a hash at the end');
    same('Feld \[0\] und `a[0]`', PageText::title('Feld [0] und `a[0]`', true), 'brackets inside a link, but not in code');
    foreach ([
        ['01', '../../etc/passwd', '01 etc passwd'], ['01', "a\u{202E}b\x00c\nd", '01 abcd'], ['', 'CON', 'CON_'], ['', 'com1.txt', 'com1.txt_'],
        ['', '???', 'Course'], ['03', '???', '03'], ['01', 'Ende...  ', '01 Ende'], ['01', 'Größe: 50 % [neu] #1 | `x`', '01 Größe 50 neu 1 x'],
        ['01', '数据结构与算法', '01 数据结构与算法'], ['01', 'Веб-сервер', '01 Веб-сервер'], ['01', '– Начало р –', '01 Начало р'],
        ['01', 'Ein sehr langer Titel, der so weitergeht, dass kein Dateisystem ihn mag', '01 Ein sehr langer Titel, der so weitergeht, dass'],
    ] as [$number, $title, $name]) {
        same($name, CourseExport::name($number, $title), 'the name for ' . json_encode($title));
    }
});

test('two files never get one name', static function (): void {
    $long = 'Ein sehr langer Titel, der so weitergeht, dass er am Ende';
    $files = exported(exportCourse([['A', '', [$long . ' eins' => 'x', $long . ' zwei' => 'y']]], '00 Vue'), ['reader' => 'obsidian']);
    same(count($files), count(array_unique(array_map(mb_strtolower(...), array_keys($files)))), 'also when both were cut short');
    same(3, count($files), 'and none is missing');
});

test('Obsidian gets the tags of a page the way it reads them', static function (): void {
    $project = exportCourse([['K', '', ['A' => 'x']]]);
    foreach ([['Vue JS', ''], ['Stufe', 'sehr leicht'], ['2026', ''], ['a: "b"', '']] as [$name, $value]) {
        Tags::attach('exporter', $project, 'project', null, $name, $value, true);
    }
    $text = exported($project, ['reader' => 'obsidian'])['01 K/01 A.md'];
    ok(str_starts_with($text, "---\ntags:\n  - \"a-b\"\n  - \"Stufe/sehr-leicht\"\n  - \"Vue-JS\"\n  - \"y2026\"\n---\n# A\n"), $text);
    ok(!str_contains(exported($project, ['reader' => 'typora'])['01 K.md'], '---'), 'and nobody else does');
});

test('the ZIP holds what the plan says, under names every system can read', static function (): void {
    if (!class_exists(ZipArchive::class)) {
        return;
    }
    $project = exportCourse([['Größe', 'Text', ['Übung' => 'x', '数据' => 'y']]], 'Kürs');
    foreach (['typora' => '', 'notion' => 'Kürs/'] as $reader => $root) {
        $export = new CourseExport($project, Readers::options(['reader' => $reader]));
        $saved = $export->save();
        same(['Kürs.zip', 'application/zip'], [$saved['name'], $saved['type']], 'a ZIP named after the course');
        $zip = new ZipArchive();
        ok($zip->open($saved['path'], ZipArchive::CHECKCONS) === true, 'it opens');
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[(string)$zip->getNameIndex($i)] = (string)$zip->getFromIndex($i);
        }
        $zip->close();
        $expected = [];
        foreach (exported($project, ['reader' => $reader]) as $path => $text) {
            $expected[$root . $path] = $text;
        }
        same($expected, $files, 'with every file and nothing else');
        // Bit eleven says that a name is UTF-8. Without it Windows shows "GrÃ¶ÃŸe".
        ok((unpack('v', substr((string)file_get_contents($saved['path']), 6, 2))[1] & 0x0800) !== 0, 'names are marked as UTF-8');
        unlink($saved['path']);
    }
    $one = (new CourseExport($project, Readers::options(['reader' => 'typora'])))->save(1);
    same('01 Größe.md', $one['name'], 'one file on its own');
    ok(str_starts_with((string)file_get_contents($one['path']), "# Größe\n"), 'is that file');
    unlink($one['path']);
});

test('a course without text, an unknown program and an unknown file are said in words', static function (): void {
    $empty = new CourseExport(exportCourse([['K', '', ['A' => '']]]), Readers::options([]));
    same([0, []], [$empty->plan()['pages'], $empty->plan()['files']], 'nothing to export');
    same(422, raises(static fn() => $empty->save(), 'saving it')->status(), 'which is no server error');
    same(422, raises(static fn() => Readers::options(['reader' => 'word']), 'a program there is no export for')->status(), 'refused');
    same(422, raises(static fn() => Readers::options(['split' => 'x']), 'a division there is not')->status(), 'refused');
    same(404, raises(static fn() => (new CourseExport(exportCourse([['K', '', ['A' => 'x']]]), Readers::options([])))->file(9), 'a file there is not')->status(), 'not found');
    foreach ([['5', 10], ['', 300], ['abc', 300], ['1e9', 50000], [250, 250]] as [$given, $kb]) {
        same($kb, Readers::options(['max_kb' => $given])['max_kb'], 'a size of ' . json_encode($given));
    }
});

test('a connected client gets the list, then each file', static function (): void {
    $project = exportCourse([['K', '', ['A' => 'Text']]]);
    $call = static fn(array $args, string $who = 'exporter'): array => (array)(Tools::call(Actor::make($who, $who, Actor::ROLE_USER), 'export_course', ['course_id' => (int)$project['id']] + $args, [])['data'] ?? []);
    $list = $call([]);
    same(['00 Vue.md', '01 K.md'], array_column($list['files'], 'name'), 'the files');
    same("# K\n\n## A\n\nText\n", $call(['file' => 1])['text'], 'and the text of one');
    same("# A\n\nText\n", $call(['reader' => 'obsidian', 'file' => 1])['text'], 'for another program');
    raises(static fn() => $call([], 'somebody-else'), 'a course of somebody else');
});

test('a file name cannot end the header it is sent in', static function (): void {
    same('attachment; filename="a _b_.zip"; filename*=UTF-8\'\'a%20%22%0D%0Ab%22.zip', Response::attachment("a \"\r\nb\".zip"), 'quotes and line breaks');
    same('attachment; filename="K_rs.zip"; filename*=UTF-8\'\'K%C3%BCrs.zip', Response::attachment('Kürs.zip'), 'and letters every browser gets');
});
