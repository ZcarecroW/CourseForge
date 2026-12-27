<?php
declare(strict_types=1);

namespace CourseForge\Ai\Batch;

use CourseForge\Support\HttpException;
use Generator;

/**
 * A provider's results file, one decoded line at a time.
 *
 * Read out of the stream the download was spooled into, so that no more than
 * one page of a course is in memory at once.
 *
 * A line that is not JSON raises. A results address that answers with a sign-in
 * page, or a notice that the service is down for the afternoon, does so with a
 * perfectly good 200, and skipping what could not be read turned that into "the
 * provider had no answer for any of these pages": every one of them written
 * off, the run closed, and the answers that had been paid for never asked for
 * again. Raised, it is a download that failed, and is tried again.
 */
final class ResultLines
{
    /**
     * @param resource $spool rewound; closed by the caller
     * @return Generator<int,array<string,mixed>>
     */
    public static function read($spool, string $label): Generator
    {
        $number = 0;
        while (($line = fgets($spool)) !== false) {
            if ($number++ === 0 && str_starts_with($line, "\xEF\xBB\xBF")) {
                $line = substr($line, 3);
            }
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $decoded = json_decode($line, true);
            if (!is_array($decoded)) {
                $html = preg_match('/<\s*(html|!doctype|head|body)\b/i', substr($line, 0, 512)) === 1;
                throw HttpException::badRequest(
                    $label . ': what came back is not the results of a batch - line ' . $number . ' is '
                    . ($html ? 'an HTML page' : 'not JSON') . '. Nothing was thrown away; they are asked for again.'
                );
            }
            yield $decoded;
        }
    }
}
