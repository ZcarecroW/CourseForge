<?php
declare(strict_types=1);

namespace CourseForge\Export;

use CourseForge\Support\HttpException;
use CourseForge\Support\Markdown;
use CourseForge\Support\Text;

/**
 * The programs a course can be exported for, and what each of them can take.
 *
 * A course is a book: a hundred and forty pages are two or three megabytes of
 * Markdown. Hardly any program that shows Markdown was made for that in one
 * file, and each gives up somewhere else. So the choice somebody makes is the
 * program, which they know, and not a number of kilobytes, which they cannot.
 * Every number can still be changed; these are where it starts.
 *
 * Where they come from (looked up on 2026-12-28):
 *
 * - Typora refuses a file over 2,000,000 bytes ("too large to render", its
 *   developer in typora-issues #1961; still so in 1.14). It is slow long before
 *   that, and formulas are what slows it most. Measured with 1.14.18, what one
 *   typed letter costs: 38 ms in 300 KB of plain text, 31 ms in 200 KB with 48
 *   code blocks and 8 diagrams, 37 ms in 100 KB with 350 formulas - and 133 ms
 *   in 200 KB with 720 of them, where it falls behind whoever types. So its
 *   limit is counted in what a file costs, see weight().
 * - GitHub cuts a README off after 500 KiB and shows other Markdown "generally
 *   less than 2 MB" (docs.github.com, About READMEs and Repository limits).
 * - Notion takes 5 MB a file on the free plan and wants the ZIP to hold one
 *   folder (notion.com/help/import-data-into-notion).
 * - Obsidian and VS Code have no limit a course could reach. Obsidian is made
 *   for many small notes; the preview of VS Code draws the whole file again.
 */
final class Readers
{
    /** Everything in one file. */
    public const ONE = 'one';
    /** One file per chapter, more where a chapter is too large. */
    public const CHAPTERS = 'chapters';
    /** One file per page, in a folder per chapter. */
    public const PAGES = 'pages';

    public const DEFAULT = 'typora';

    /** The limits somebody may ask for, in kilobytes of a thousand bytes. */
    private const SMALLEST_KB = 10;
    private const LARGEST_KB = 50000;

    /**
     * `weigh`: formulas, code and diagrams count for more than their bytes.
     * `second`: the number a heading gets that there has been one of already.
     *           "#exercises-1" is the second at GitHub, and the first in Typora.
     * `start`: the name of the file with the contents, when it is not the course's.
     * `folder`: everything in the ZIP stands in one folder.
     * `named`: a link into a file names the heading itself, not an anchor made of it.
     * `tags`: a page brings its tags along, as Obsidian's properties.
     *
     * @var array<string,array<string,mixed>>
     */
    private const CATALOGUE = [
        'typora' => [
            'label' => 'Typora',
            'icon' => 'pen',
            'description' => 'One file per chapter, small enough for Typora to stay quick. It does not open files over 2 MB.',
            'split' => self::CHAPTERS,
            'max_kb' => 300,
            'weigh' => true,
            'second' => 2,
        ],
        'obsidian' => [
            'label' => 'Obsidian',
            'icon' => 'layers',
            'description' => 'One note per page, in a folder per chapter, linked with each other. Tags come along as properties.',
            'split' => self::PAGES,
            'max_kb' => 1000,
            'named' => true,
            'tags' => true,
        ],
        'vscode' => [
            'label' => 'VS Code',
            'icon' => 'code',
            'description' => 'One file per chapter, up to 1 MB each, so that the preview stays quick.',
            'split' => self::CHAPTERS,
            'max_kb' => 1000,
        ],
        'github' => [
            'label' => 'GitHub',
            'icon' => 'git-branch',
            'description' => 'One file per chapter, up to 500 KB each, and a README that leads to them.',
            'split' => self::CHAPTERS,
            'max_kb' => 500,
            'start' => 'README',
        ],
        'notion' => [
            'label' => 'Notion',
            'icon' => 'book',
            'description' => 'One file per page. Import the ZIP into Notion as it is: Settings, Import, ZIP.',
            'split' => self::PAGES,
            'max_kb' => 5000,
            'folder' => true,
        ],
        'other' => [
            'label' => 'Another app',
            'icon' => 'sliders',
            'description' => 'You decide: one file per chapter or per page, and how large a file may get.',
            'split' => self::CHAPTERS,
            'max_kb' => 500,
        ],
        'one' => [
            'label' => 'One single file',
            'icon' => 'file-text',
            'description' => 'The whole course in one piece. Many programs are slow with that, or do not open it.',
            'split' => self::ONE,
            'max_kb' => 0,
        ],
    ];

    /**
     * The catalogue as the screen shows it.
     *
     * @return array<int,array{key:string,label:string,icon:string,description:string,split:string,max_kb:int}>
     */
    public static function catalogue(): array
    {
        return array_map(static fn(string $key, array $reader): array => ['key' => $key]
            + array_intersect_key($reader, array_flip(['label', 'icon', 'description', 'split', 'max_kb'])), array_keys(self::CATALOGUE), self::CATALOGUE);
    }

    /** @return string[] */
    public static function keys(): array
    {
        return array_keys(self::CATALOGUE);
    }

    /**
     * What somebody asked for, completed from the program they chose.
     *
     * @param array{reader?:string,split?:string,max_kb?:mixed,contents?:bool,intros?:bool,numbers?:bool} $given
     * @return array{reader:string,split:string,max_kb:int,contents:bool,intros:bool,numbers:bool,weigh:bool,second:int,named:bool,start:string,folder:bool,tags:bool}
     */
    public static function options(array $given): array
    {
        $key = (string)($given['reader'] ?? '') ?: self::DEFAULT;
        $reader = self::CATALOGUE[$key] ?? throw HttpException::unprocessable(
            'There is no export for "' . Text::snippet($key, 40) . '". Choose one of: ' . implode(', ', self::keys()) . '.'
        );
        $split = (string)($given['split'] ?? '') ?: $reader['split'];
        if (!in_array($split, [self::ONE, self::CHAPTERS, self::PAGES], true)) {
            throw HttpException::unprocessable('A course is divided into "chapters" or "pages", or stays "one" file.');
        }

        return [
            'reader' => $key,
            'split' => $split,
            // Another division starts at the program's own limit; one file has none.
            'max_kb' => $split === self::ONE ? 0 : Text::whole(
                ($given['max_kb'] ?? '') === '' ? null : $given['max_kb'],
                self::SMALLEST_KB,
                self::LARGEST_KB,
                $reader['max_kb'] ?: self::CATALOGUE['other']['max_kb']
            ),
            'contents' => (bool)($given['contents'] ?? true),
            'intros' => (bool)($given['intros'] ?? true),
            'numbers' => (bool)($given['numbers'] ?? false),
            'weigh' => (bool)($reader['weigh'] ?? false),
            'second' => (int)($reader['second'] ?? 1),
            'named' => (bool)($reader['named'] ?? false),
            'start' => (string)($reader['start'] ?? ''),
            'folder' => (bool)($reader['folder'] ?? false),
            'tags' => (bool)($reader['tags'] ?? false),
        ];
    }

    /**
     * What a text costs the program that shows it, in bytes of plain text. The
     * text as it goes out, with its formulas in dollar signs.
     *
     * Only for Typora, which is the one that was measured: a formula or a code
     * block costs it about as much as 500 bytes of text, a diagram 3,000.
     */
    public static function weight(string $markdown): int
    {
        $weight = strlen($markdown);
        foreach (Markdown::segments($markdown, false) as $segment) {
            $weight += $segment['code']
                ? (preg_match('/^\W*mermaid\b/', $segment['text']) === 1 ? 3000 : 500)
                : 500 * intdiv((int)preg_match_all('/(?<!\\\\)\$+/', $segment['text']), 2);
        }
        return $weight;
    }
}
