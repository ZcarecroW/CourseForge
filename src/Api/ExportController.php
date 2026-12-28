<?php
declare(strict_types=1);

namespace CourseForge\Api;

use CourseForge\Export\CourseExport;
use CourseForge\Export\Readers;
use CourseForge\Security\Access;
use CourseForge\Security\Actor;
use CourseForge\Support\HttpException;
use CourseForge\Support\Request;
use CourseForge\Support\Response;
use CourseForge\Support\Runtime;

/** A course as Markdown files: what they would be, and the files themselves. */
final class ExportController
{
    /**
     * The programs there are, and what the export would be for the one chosen.
     *
     * @return array<string,mixed>
     */
    public static function show(Request $request, ?Actor $actor): array
    {
        return ['readers' => Readers::catalogue(), 'export' => self::export($request, $actor)->plan()];
    }

    /** All of it, or with `file` only that one of the plan's files. Never comes back. */
    public static function download(Request $request, ?Actor $actor): never
    {
        $only = $request->query('file') === '' ? null : $request->queryInt('file', -1);
        ['path' => $path, 'name' => $name, 'type' => $type] = self::export($request, $actor)->save($only);
        Response::download($path, $name, $type);
    }

    private static function export(Request $request, ?Actor $actor): CourseExport
    {
        $me = $actor ?? throw HttpException::unauthorized();
        $project = Access::project($me, $request->id('id'));
        Runtime::beginLongRequest();

        return new CourseExport($project, Readers::options([
            'reader' => $request->query('reader'),
            'split' => $request->query('split'),
            'max_kb' => $request->query('max_kb'),
            'contents' => $request->queryBool('contents', true),
            'intros' => $request->queryBool('intros', true),
            'numbers' => $request->queryBool('numbers'),
        ]));
    }
}
