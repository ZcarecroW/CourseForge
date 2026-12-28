<?php
declare(strict_types=1);

namespace CourseForge\Export;

use CourseForge\Domain\AutoLinker;
use CourseForge\Domain\Chapters;
use CourseForge\Domain\LinkIndex;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Tags;
use CourseForge\Support\HttpException;
use CourseForge\Support\Text;
use Generator;
use RuntimeException;
use ZipArchive;

/**
 * A whole course as Markdown files somebody can take away.
 *
 * Two things make this more than writing the pages one after another. The
 * headings: a page's own ones have to end up below its title, its title below
 * its chapter's and that below the course's, in the six levels there are - see
 * PageText::below(). And the size: a file has to be one the program can open,
 * so the course is divided where a reader would divide it, at its chapters,
 * then between two pages, and inside a page only when nothing else is left.
 *
 * The work goes in two rounds, because a cross reference has to say in which
 * file its target ended up, and that is known only after every page has been
 * looked at. The first round measures the pages and lays out the files; the
 * second writes them. Texts are held a chapter at a time: a large course is
 * more than a server gives one request.
 */
final class CourseExport
{
    /** Below this, the texts of a course are kept between the two rounds. */
    private const KEEP_BYTES = 16_000_000;

    /** After this much text the archive is written out, which it otherwise is only at the end. */
    private const FLUSH_BYTES = 16_000_000;

    /** How long a name may be. Windows gives a whole path 260 characters, and there are folders in front. */
    private const NAME_CHARS = 50;

    /** An export nobody has fetched any more. */
    private const STALE_SECONDS = 3600;

    /** @var array<int,array{id:int,number:int,title:string,intro:string,pages:int[]}> the chapters that have something to show */
    private array $chapters = [];

    /** @var array<int,array{id:int,chapter:int,number:string,title:string,tags:string[]}> */
    private array $pages = [];

    /** @var array<int,array<string,mixed>> see layOut() */
    private array $files = [];

    /** @var array<string,array{file:int,anchor:string}> where a chapter or a page ended up */
    private array $places = [];

    /** @var array<int,int[]> page => the files it went into, more than one when it was cut */
    private array $spread = [];

    /** @var array<int,array<int,string[]>> chapter => page => its text in pieces, as far as it is kept */
    private array $texts = [];
    private int $kept = 0;

    /** What stands for the address of a target until it has one. Letters and digits, so nothing changes it on the way. */
    private readonly string $mark;
    private readonly LinkIndex $index;
    private readonly string $title;
    /** How many digits the number of a chapter has. */
    private readonly int $digits;
    /** The most bytes an address can come to. */
    private int $longest = 0;
    private int $missing = 0;
    private int $bold = 0;

    /**
     * @param array<string,mixed> $project
     * @param array{reader:string,split:string,max_kb:int,contents:bool,intros:bool,numbers:bool,weigh:bool,second:int,named:bool,start:string,folder:bool,tags:bool} $options see Readers::options()
     */
    public function __construct(private readonly array $project, private readonly array $options)
    {
        $projectId = (int)$project['id'];
        $this->title = Projects::bookTitle($project);
        $this->mark = 'cfx' . bin2hex(random_bytes(6));

        $tags = $options['tags'] ? Tags::resolved($projectId)['effective']['page'] : [];
        $entries = [];
        $inChapter = [];
        foreach (Chapters::ordered($projectId) as $i => $chapter) {
            $id = (int)$chapter['id'];
            $this->chapters[$id] = [
                'id' => $id,
                'number' => $i + 1,
                'title' => Text::tidy((string)$chapter['title']),
                'intro' => (string)$chapter['description'],
                'pages' => [],
            ];
        }
        foreach (Pages::outline($projectId) as $page) {
            $id = (int)$page['id'];
            $chapter = (int)$page['chapter_id'];
            $number = $inChapter[$chapter] = ($inChapter[$chapter] ?? 0) + 1;
            if (!$page['written']) {
                $this->missing++;
            } else {
                $this->chapters[$chapter]['pages'][] = $id;
                $this->pages[$id] = [
                    'id' => $id,
                    'chapter' => $chapter,
                    'number' => $this->chapters[$chapter]['number'] . '.' . $number,
                    'title' => Text::tidy((string)$page['title']),
                    'tags' => self::tags($tags[$id] ?? []),
                ];
            }
            // A page without text is known all the same: a reference to it is
            // not to be taken for one to another page with nearly its title.
            $entries[] = ['type' => 'page', 'id' => $id, 'title' => (string)$page['title'], 'chapter' => $chapter,
                'url' => $page['written'] ? $this->mark . 'p' . $id . 'x' : ''];
        }
        // Chapters first, as everywhere a link is looked up: of a chapter and a
        // page with one title, the page is meant.
        $this->index = LinkIndex::fromEntries([...array_map(fn(array $chapter): array => [
            'type' => 'chapter',
            'id' => $chapter['id'],
            'title' => $chapter['title'],
            'chapter' => $chapter['id'],
            'url' => $chapter['pages'] === [] ? '' : $this->mark . 'c' . $chapter['id'] . 'x',
        ], array_values($this->chapters)), ...$entries]);

        $this->digits = max(2, strlen((string)count($this->chapters)));
        $this->chapters = array_filter($this->chapters, static fn(array $chapter): bool => $chapter['pages'] !== []);
        foreach ($this->pages as $page) {
            $this->longest = max($this->longest, strlen(self::encoded(
                '../' . self::name('000-00', $this->chapters[$page['chapter']]['title']) . '/' . self::name('000-00', $page['title'])
            )) + strlen($this->anchor($page['title'])) + 20);
        }
        if ($this->pages !== []) {
            $this->layOut();
        }
    }

    /* ----------------------------------------------------------- what comes out */

    /**
     * What the export will be, without handing anything out.
     *
     * @return array<string,mixed>
     */
    public function plan(): array
    {
        $files = [];
        $bytes = 0;
        foreach ($this->files as $i => $file) {
            $size = 0;
            foreach ($this->write($i) as $chunk) {
                $size += strlen($chunk);
            }
            $bytes += $size;
            $files[] = [
                'folder' => $file['folder'],
                'name' => $file['name'],
                'bytes' => $size,
                'pages' => count(array_unique(array_column($file['pieces'], 'page'))),
                'too_large' => $file['too_large'] || ($this->options['max_kb'] > 0 && $size > $this->options['max_kb'] * 1000),
            ];
        }

        return array_diff_key($this->options, array_flip(['weigh', 'second', 'named', 'start', 'folder', 'tags'])) + [
            'files' => $files,
            'bytes' => $bytes,
            'pages' => count($this->pages),
            'missing' => $this->missing,
            'bold' => $this->bold,
            'name' => $this->downloadName(),
            'can_zip' => class_exists(ZipArchive::class),
        ];
    }

    /**
     * One of the files, by its place in the plan.
     *
     * @return array{name:string,text:string}
     */
    public function file(int $number): array
    {
        return ['name' => $this->at($number)['name'], 'text' => implode('', iterator_to_array($this->write($number), false))];
    }

    /** @return array<string,mixed> */
    private function at(int $number): array
    {
        return $this->files[$number]
            ?? throw HttpException::notFound('File not found. The course may have changed since the list was made.');
    }

    /**
     * The export as one file on the server's disk: the Markdown when there is
     * one file, and a ZIP when there are several. Whoever asked removes it.
     *
     * On the disk and not in memory, and complete before anything is sent: an
     * export that fails half way is then an error message and not half a file.
     *
     * @param int|null $only one of the plan's files, by its place there, instead of all of them
     * @return array{path:string,name:string,type:string}
     */
    public function save(?int $only = null): array
    {
        if ($this->files === []) {
            throw HttpException::unprocessable('No page of this course has any text yet, so there is nothing to export.');
        }
        $name = $only === null ? $this->downloadName() : $this->at($only)['name'];
        $zip = $only === null && count($this->files) > 1;
        if ($zip && !class_exists(ZipArchive::class)) {
            throw new HttpException('This server cannot make ZIP files: PHP\'s "zip" extension is switched off. '
                . 'Download the files one at a time, or export the course as one single file.', 501);
        }

        $path = self::temporary();
        try {
            $zip ? $this->saveZip($path) : $this->saveText($path, $only ?? 0);
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }
        return ['path' => $path, 'name' => $name, 'type' => $zip ? 'application/zip' : 'text/markdown; charset=utf-8'];
    }

    private function saveText(string $path, int $number): void
    {
        $handle = @fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException('The export could not be written to ' . $path . '.');
        }
        foreach ($this->write($number) as $chunk) {
            if (@fwrite($handle, $chunk) !== strlen($chunk)) {
                fclose($handle);
                throw new RuntimeException('The export could not be written to ' . $path . '. The disk may be full.');
            }
        }
        fclose($handle);
    }

    private function saveZip(string $path): void
    {
        $zip = new ZipArchive();
        $open = static function (int $how) use ($zip, $path): void {
            if ($zip->open($path, $how) !== true) {
                throw new RuntimeException('The archive ' . $path . ' could not be created.');
            }
        };
        $close = static function () use ($zip, $path): void {
            if (!@$zip->close()) {
                throw new RuntimeException('The archive ' . $path . ' could not be written. The disk may be full.');
            }
        };

        $open(ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $waiting = 0;
        foreach (array_keys($this->files) as $i) {
            $text = $this->file($i)['text'];
            if (!$zip->addFromString($this->pathOf($i, true), $text, ZipArchive::FL_ENC_UTF_8)) {
                throw new RuntimeException('A file could not be put into the archive ' . $path . '.');
            }
            // Everything added waits in memory until the archive is closed.
            $waiting += strlen($text);
            if ($waiting > self::FLUSH_BYTES) {
                $close();
                $open(ZipArchive::CREATE);
                $waiting = 0;
            }
        }
        $close();
    }

    /** A name in the data directory, which is writable and out of reach from outside. */
    private static function temporary(): string
    {
        $directory = CF_DATA . '/exports';
        if (!is_dir($directory) && !@mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('The folder ' . $directory . ' could not be created.');
        }
        foreach (glob($directory . '/*') ?: [] as $old) {
            if ((int)@filemtime($old) < time() - self::STALE_SECONDS) {
                @unlink($old);
            }
        }
        return $directory . '/' . bin2hex(random_bytes(16));
    }

    /* ------------------------------------------------------------- the layout */

    /**
     * First round: looks at every page, and decides which file it goes into.
     *
     * A file is `kind` (one, start, chapter, page), its `folder` and `name`, the
     * `chapter` it belongs to, which `part` of how many `parts` it is, and its
     * `pieces`: which page, and from where to where in that page's own pieces.
     */
    private function layOut(): void
    {
        $split = $this->options['split'];
        $room = $this->room();

        if ($split === Readers::ONE) {
            $this->files[] = self::describe('one', '', self::fileName('', $this->title), 0);
        } else {
            $name = $this->options['start'] ?: self::fileName(str_repeat('0', $this->digits), $this->title);
            $this->files[] = self::describe('start', '', $name, 0);
        }

        foreach ($this->chapters as $id => $chapter) {
            $pieces = [];   // [page, piece, size] of every piece of the chapter, in order
            $headings = [];
            foreach ($chapter['pages'] as $pageId) {
                foreach ($this->pieces($pageId) as $n => $piece) {
                    $shown = PageText::below($piece, $this->level());
                    $headings[$pageId][$n] = $shown['headings'];
                    $pieces[] = [$pageId, $n, $this->size($piece) + strlen($this->pages[$pageId]['title']) + 20];
                    $this->bold += $shown['bold'];
                }
            }

            $number = self::padded($chapter['number'], $this->digits);
            if ($split === Readers::ONE) {
                $this->place($pieces, $headings, 0, $id);
                continue;
            }
            if ($split === Readers::CHAPTERS) {
                $intro = $this->options['intros'] ? strlen($chapter['intro']) + 2 : 0;
                $parts = self::divide(array_column($pieces, 2), $room, $intro);
                foreach ($parts as $part => $indexes) {
                    $this->files[] = self::describe('chapter', '', self::fileName($number, $chapter['title'], $part + 1, count($parts)), $id, $part + 1, count($parts));
                    $this->place(array_map(static fn(int $i): array => $pieces[$i], $indexes), $headings, count($this->files) - 1, $id, $room);
                }
                continue;
            }

            $folder = self::name($number, $chapter['title']);
            if ($this->options['intros'] && trim($chapter['intro']) !== '') {
                $this->files[] = self::describe('intro', $folder, self::fileName('00', $chapter['title']), $id);
                $this->places['c' . $id] = ['file' => count($this->files) - 1, 'anchor' => ''];
            }
            $width = max(2, strlen((string)count($chapter['pages'])));
            foreach ($chapter['pages'] as $pageId) {
                $own = array_values(array_filter($pieces, static fn(array $piece): bool => $piece[0] === $pageId));
                $parts = self::divide(array_column($own, 2), $room);
                $page = self::padded((int)explode('.', $this->pages[$pageId]['number'])[1], $width);
                foreach ($parts as $part => $indexes) {
                    $this->files[] = self::describe('page', $folder, self::fileName($page, $this->pages[$pageId]['title'], $part + 1, count($parts)), $id, $part + 1, count($parts));
                    $this->place(array_map(static fn(int $i): array => $own[$i], $indexes), $headings, count($this->files) - 1, $id, $room);
                }
            }
        }
        $this->nameApart();
    }

    /** @return array<string,mixed> */
    private static function describe(string $kind, string $folder, string $name, int $chapter, int $part = 1, int $parts = 1): array
    {
        return ['kind' => $kind, 'folder' => $folder, 'name' => $name . '.md', 'chapter' => $chapter, 'part' => $part, 'parts' => $parts, 'pieces' => [], 'seen' => [], 'too_large' => false];
    }

    /**
     * Puts pieces into a file, and notes under which anchor a page is found there.
     *
     * @param array<int,array{0:int,1:int,2:int}> $pieces
     * @param array<int,array<int,string[]>> $headings page => piece => its headings
     */
    private function place(array $pieces, array $headings, int $number, int $chapterId, int $room = PHP_INT_MAX): void
    {
        $file = &$this->files[$number];
        if (in_array($file['kind'], ['one', 'chapter'], true)) {
            $anchor = $this->anchorIn($file['seen'], $this->numbered('chapter', $chapterId));
            $this->places['c' . $chapterId] ??= ['file' => $number, 'anchor' => $file['kind'] === 'one' ? $anchor : ''];
        } else {
            $this->places['c' . $chapterId] ??= ['file' => $number, 'anchor' => ''];
        }
        foreach ($pieces as [$pageId, $n]) {
            $last = count($file['pieces']) - 1;
            if ($last >= 0 && $file['pieces'][$last]['page'] === $pageId) {
                $file['pieces'][$last]['to'] = $n;      // two neighbours that did fit into one file
            } else {
                $file['pieces'][] = ['page' => $pageId, 'from' => $n, 'to' => $n];
                $this->spread[$pageId][] = $number;
                $anchor = $this->anchorIn($file['seen'], $this->numbered('page', $pageId));
                $this->places['p' . $pageId] ??= ['file' => $number, 'anchor' => $file['kind'] === 'page' ? '' : $anchor];
            }
            foreach ($headings[$pageId][$n] as $heading) {
                $this->anchorIn($file['seen'], $heading);
            }
        }
        $file['too_large'] = array_sum(array_column($pieces, 2)) > $room;
    }

    /** What a link has to say to lead to a heading. */
    private function anchor(string $heading): string
    {
        // Obsidian looks for the words, and for the signs of its own links in vain.
        return $this->options['named']
            ? self::encoded(Text::tidy((string)preg_replace('/[#|^:%\[\]\\\\]+/', ' ', PageText::plain($heading))))
            : PageText::anchor($heading);
    }

    /**
     * The anchor the next heading of a file gets: the second "Exercises" is
     * "exercises-1", or -2 where a program counts from the first. Where the
     * heading is named, there is only the first.
     *
     * @param array<string,int> $seen
     */
    private function anchorIn(array &$seen, string $heading): string
    {
        $anchor = $first = $this->anchor($heading);
        while (isset($seen[$anchor]) && !$this->options['named']) {
            $anchor = $first . '-' . $seen[$first]++;
        }
        $seen[$anchor] = $this->options['second'];
        return $anchor;
    }

    /**
     * Divides a row of sizes into as few groups as it takes for none to be over
     * the limit, and then as evenly as that many groups allow: two halves
     * rather than a full file and a stub.
     *
     * @param int[] $sizes
     * @param int $before what the first group already holds. It stays alone when nothing fits beside it
     * @return array<int,int[]> indexes into $sizes
     */
    private static function divide(array $sizes, int $max, int $before = 0): array
    {
        $fill = static function (int $limit) use ($sizes, $before): array {
            $groups = [[]];
            $sum = $before;
            foreach ($sizes as $i => $size) {
                if ($sum > 0 && $sum + $size > $limit) {
                    $groups[] = [];
                    $sum = 0;
                }
                $groups[count($groups) - 1][] = $i;
                $sum += $size;
            }
            return $groups;
        };

        $groups = count($fill($max));
        if ($groups === 1) {
            return $fill($max);
        }
        $low = min($max, max($sizes));
        $high = $max;
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            count($fill($middle)) <= $groups ? $high = $middle : $low = $middle + 1;
        }
        return $fill($high);
    }

    /** Two chapters whose names were cut to the same letters keep apart by their numbers. Without any, by one more. */
    private function nameApart(): void
    {
        $taken = [];
        foreach ($this->files as $i => $file) {
            $name = substr($file['name'], 0, -3);
            for ($n = 2; isset($taken[mb_strtolower($file['folder'] . '/' . $this->files[$i]['name'])]); $n++) {
                $this->files[$i]['name'] = $name . ' ' . $n . '.md';
            }
            $taken[mb_strtolower($file['folder'] . '/' . $this->files[$i]['name'])] = true;
        }
    }

    /* -------------------------------------------------------------- the texts */

    /**
     * Second round: a file, piece by piece.
     *
     * @return Generator<int,string>
     */
    private function write(int $number): Generator
    {
        $file = $this->files[$number];
        $chapter = $this->chapters[$file['chapter']] ?? null;
        $of = $file['parts'] > 1 ? ' (' . $file['part'] . '/' . $file['parts'] . ')' : '';
        $link = $this->linker($number);

        if ($file['kind'] === 'one' || $file['kind'] === 'start') {
            yield '# ' . PageText::title($this->title) . "\n";
            if ($this->options['intros']) {
                yield self::paragraphs($this->intro((string)$this->project['book_desc']));
            }
            if ($this->options['contents']) {
                yield "\n" . $link($this->contents());
            }
        }
        if ($file['kind'] === 'start' || $chapter === null && $file['kind'] !== 'one') {
            return;
        }
        if ($file['kind'] === 'chapter' || $file['kind'] === 'intro') {
            yield '# ' . PageText::title($this->numbered('chapter', $chapter['id'])) . $of . "\n";
            if ($file['part'] === 1 && $this->options['intros']) {
                yield self::paragraphs($this->intro($chapter['intro']));
            }
        }

        $open = 0;
        foreach ($file['pieces'] as $piece) {
            $page = $this->pages[$piece['page']];
            if ($file['kind'] === 'one' && $page['chapter'] !== $open) {
                $open = $page['chapter'];
                yield "\n## " . PageText::title($this->numbered('chapter', $open)) . "\n";
                if ($this->options['intros']) {
                    yield self::paragraphs($this->intro($this->chapters[$open]['intro']));
                }
            }
            if ($file['kind'] === 'page' && $page['tags'] !== []) {
                yield "---\ntags:\n" . implode('', array_map(static fn(string $tag): string => '  - "' . $tag . "\"\n", $page['tags'])) . "---\n";
            }

            $pieces = $this->pieces($page['id']);
            $text = implode("\n\n", array_slice($pieces, $piece['from'], $piece['to'] - $piece['from'] + 1));
            $whole = $piece['from'] === 0 && $piece['to'] === count($pieces) - 1;
            yield ($file['kind'] === 'page' ? '' : "\n") . str_repeat('#', $this->level()) . ' '
                . PageText::title($this->numbered('page', $page['id']))
                . ($whole ? '' : ($file['kind'] === 'page' ? $of : $this->share($page['id'], $number))) . "\n";
            yield "\n" . $link(PageText::below($text, $this->level())['text']) . "\n";
        }
    }

    /** " (2/3)": the which part of a page a file holds, when the page went over more than one. */
    private function share(int $pageId, int $number): string
    {
        $in = $this->spread[$pageId];
        return count($in) < 2 ? '' : ' (' . ((int)array_search($number, $in, true) + 1) . '/' . count($in) . ')';
    }

    /** The list of everything, each a link to where it is. */
    private function contents(): string
    {
        $lines = [];
        foreach ($this->chapters as $id => $chapter) {
            $lines[] = '- [' . PageText::title($this->numbered('chapter', $id), true) . '](' . $this->mark . 'c' . $id . 'x)';
            foreach ($chapter['pages'] as $pageId) {
                $lines[] = '  - [' . PageText::title($this->numbered('page', $pageId), true) . '](' . $this->mark . 'p' . $pageId . 'x)';
            }
        }
        return implode("\n", $lines) . "\n";
    }

    /**
     * Puts the addresses in, as they are from one particular file.
     *
     * @return callable(string):string
     */
    private function linker(int $from): callable
    {
        return fn(string $text): string => (string)preg_replace_callback(
            '/' . $this->mark . '([cp]\d+)x/',
            fn(array $m): string => $this->address($this->places[$m[1]] ?? null, $from),
            $text
        );
    }

    /** @param array{file:int,anchor:string}|null $place */
    private function address(?array $place, int $from): string
    {
        if ($place === null) {
            return '#';
        }
        $anchor = $place['anchor'] === '' ? '' : '#' . $place['anchor'];
        if ($place['file'] === $from) {
            return $anchor === '' ? '#' : $anchor;
        }
        $here = $this->files[$from]['folder'];
        $there = $this->files[$place['file']]['folder'];
        $path = ($here !== '' && $here !== $there ? '../' : '') . ($there !== '' && $here !== $there ? $there . '/' : '') . $this->files[$place['file']]['name'];
        return self::encoded($path) . $anchor;
    }

    /** Spaces and brackets would end an address. Letters of any language are fine as they are. */
    private static function encoded(string $path): string
    {
        return str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $path);
    }

    /**
     * One page as the pieces it is made of: one, unless it is over the limit by
     * itself. Formulas and references are as a reader takes them; headings and
     * addresses are still to come.
     *
     * A whole chapter is prepared at a time and kept, because all of it is
     * needed twice, and by neighbours.
     *
     * @return string[]
     */
    private function pieces(int $pageId): array
    {
        $chapterId = $this->pages[$pageId]['chapter'];
        if (isset($this->texts[$chapterId])) {
            return $this->texts[$chapterId][$pageId];
        }
        $room = $this->room();
        $texts = [];
        $bytes = 0;
        foreach (Pages::contents((int)$this->project['id'], $this->chapters[$chapterId]['pages']) as $id => $content) {
            $text = trim(str_replace(["\r\n", "\r"], "\n", $content), "\n");
            $text = PageText::formulas($text);
            $text = AutoLinker::apply($text, $this->index, $id, true)['content'];
            if ($this->options['split'] !== Readers::PAGES) {
                $text = PageText::ownLabels($text, str_replace('.', '-', $this->pages[$id]['number']));
            }
            $text = rtrim($text);
            $texts[$id] = $this->size($text) <= $room ? [$text] : PageText::pieces($text, $room, $this->size(...));
            $bytes += strlen($text);
        }
        if ($this->kept + $bytes > self::KEEP_BYTES) {
            $this->texts = [];
            $this->kept = 0;
        }
        $this->kept += $bytes;
        $this->texts[$chapterId] = $texts;
        return $texts[$pageId];
    }

    /** What a text counts for, with every reference in it as long as the longest address there is. */
    private function size(string $text): int
    {
        return ($this->options['weigh'] ? Readers::weight($text) : strlen($text))
            + substr_count($text, $this->mark) * $this->longest;
    }

    /** What the pages of a file may come to. The rest is for the headings and the tags it has around them. */
    private function room(): int
    {
        return $this->options['split'] === Readers::ONE ? PHP_INT_MAX : max(2000, $this->options['max_kb'] * 1000 - 1200);
    }

    /** The level a page's title stands at: below the course and the chapter, as far as they are in its file. */
    private function level(): int
    {
        return match ($this->options['split']) {
            Readers::ONE => 3,
            Readers::CHAPTERS => 2,
            default => 1,
        };
    }

    /** A description as paragraphs. It is plain text with a little emphasis, so a "<" in it is one. */
    private function intro(string $description): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $description));
        return PageText::formulas((string)preg_replace('/(?<!\\\\)<(?=[a-z\/!?])/i', '\\<', $text));
    }

    private static function paragraphs(string $text): string
    {
        return $text === '' ? '' : "\n" . $text . "\n";
    }

    private function numbered(string $what, int $id): string
    {
        $item = $what === 'page' ? $this->pages[$id] : $this->chapters[$id];
        return ($this->options['numbers'] ? $item['number'] . ' ' : '') . $item['title'];
    }

    /**
     * Tags the way Obsidian takes them: no spaces, and a value below its name.
     *
     * @param array<int,array<string,mixed>> $tags
     * @return string[]
     */
    private static function tags(array $tags): array
    {
        $part = static fn(string $text): string => trim((string)preg_replace('/[^\p{L}\p{M}\p{N}_\/]+/u', '-', $text), '-/');
        $out = [];
        foreach ($tags as $tag) {
            $name = trim($part((string)$tag['name']) . '/' . $part((string)($tag['value'] ?? '')), '/');
            if ($name !== '') {
                $out[] = preg_match('/[^\d\/]/u', $name) === 1 ? $name : 'y' . $name;    // "2026" alone is no tag
            }
        }
        sort($out, SORT_STRING | SORT_FLAG_CASE);
        return $out;
    }

    /* -------------------------------------------------------------- the names */

    private static function padded(int $number, int $width): string
    {
        return str_pad((string)$number, $width, '0', STR_PAD_LEFT);
    }

    private static function fileName(string $number, string $title, int $part = 1, int $parts = 1): string
    {
        return self::name($parts > 1 ? $number . '-' . self::padded($part, strlen((string)$parts)) : $number, $title);
    }

    /**
     * A title as the name of a file, on every system and in every link.
     *
     * Titles come from a model or from a person, so nothing in them is taken as
     * given: what Windows or Obsidian refuse goes, and with it everything that
     * would let a name leave its folder or read differently from what it is.
     */
    public static function name(string $number, string $title): string
    {
        if (class_exists(\Normalizer::class)) {
            $title = \Normalizer::normalize($title, \Normalizer::FORM_C) ?: $title;
        }
        $title = (string)preg_replace(['/[\p{C}]+/u', '/[<>:"\/\\\\|?*#^\[\]%`]+/u', '/\s+/u'], ['', ' ', ' '], $title);
        if (mb_strlen($title) > self::NAME_CHARS) {
            $cut = mb_substr($title, 0, self::NAME_CHARS);
            $space = mb_strrpos($cut, ' ');
            $title = $space !== false && $space > self::NAME_CHARS / 2 ? mb_substr($cut, 0, $space) : $cut;
        }
        // By letters and not by bytes, as trim() would: the second half of many
        // a Cyrillic letter is a byte of a dash as well.
        $name = trim($number . ' ' . preg_replace('/^[\s.,;\-\x{2013}\x{2014}]+|[\s.,;\-\x{2013}\x{2014}]+$/u', '', $title));
        if ($name === '') {
            return 'Course';
        }
        // Windows keeps these for devices, whatever stands behind the dot.
        return preg_match('/^(?:con|prn|aux|nul|com\d|lpt\d)(?:\.|$)/i', $name) === 1 ? $name . '_' : $name;
    }

    private function downloadName(): string
    {
        return self::name('', $this->title) . (count($this->files) > 1 ? '.zip' : '.md');
    }

    private function pathOf(int $number, bool $inZip = false): string
    {
        $file = $this->files[$number];
        return ($inZip && $this->options['folder'] ? self::name('', $this->title) . '/' : '')
            . ($file['folder'] === '' ? '' : $file['folder'] . '/') . $file['name'];
    }
}
