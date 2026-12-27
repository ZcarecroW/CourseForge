<?php
declare(strict_types=1);

namespace CourseForge\Publish;

use CourseForge\Support\Config;
use CourseForge\Support\Http;
use CourseForge\Support\HttpException;
use CourseForge\Support\HttpResult;

/**
 * The BookStack REST API, reduced to what CourseForge needs.
 *
 * Everything is created once and updated in place afterwards, so a re-push
 * never duplicates a book, chapter or page. Reads distinguish carefully
 * between "the item is gone" (a real 404) and "I could not ask" (anything
 * else), because treating a transport error as "gone" would recreate the whole
 * course as a duplicate.
 */
class BookStackClient
{
    private readonly string $baseUrl;
    private readonly int $timeout;

    public function __construct(string $baseUrl, private readonly string $tokenId, private readonly string $tokenSecret)
    {
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->timeout = max(15, Config::int('app.bookstack_timeout_seconds', 240));
    }

    /** @param array<string,mixed> $profile */
    public static function fromProfile(array $profile, string $instanceId): self
    {
        foreach ((array)($profile['bookstack'] ?? []) as $instance) {
            if ((string)($instance['id'] ?? '') === $instanceId) {
                $client = new self(
                    (string)($instance['base_url'] ?? ''),
                    (string)($instance['token_id'] ?? ''),
                    (string)($instance['token_secret'] ?? '')
                );
                $client->assertConfigured((string)($instance['name'] ?? 'BookStack'));
                return $client;
            }
        }
        throw HttpException::unprocessable('BookStack instance "' . $instanceId . '" is not part of this profile.');
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /* -------------------------------------------------------------- shelves */

    /** @return array<int,array{id:int,name:string}> */
    public function shelves(): array
    {
        $out = [];
        $offset = 0;
        do {
            $data = $this->call('GET', '/shelves?count=100&offset=' . $offset . '&sort=%2Bname');
            foreach ((array)($data['data'] ?? []) as $shelf) {
                $out[] = ['id' => (int)$shelf['id'], 'name' => (string)$shelf['name']];
            }
            $total = (int)($data['total'] ?? count($out));
            $offset += 100;
        } while (count($out) < $total && $offset < 100000);

        return $out;
    }

    public function attachBookToShelf(int $shelfId, int $bookId): void
    {
        $shelf = $this->call('GET', '/shelves/' . $shelfId);

        // A shelf lists its books as objects, but some versions and proxies
        // hand back bare ids – accept either rather than crashing the push.
        $books = [];
        foreach ((array)($shelf['books'] ?? []) as $book) {
            $id = is_array($book) ? (int)($book['id'] ?? 0) : (int)$book;
            if ($id > 0) {
                $books[] = $id;
            }
        }
        if (in_array($bookId, $books, true)) {
            return;
        }

        $books[] = $bookId;
        $this->call('PUT', '/shelves/' . $shelfId, [
            'name' => (string)($shelf['name'] ?? ''),
            'books' => array_values(array_unique($books)),
        ]);
    }

    /** Takes a book off a shelf. A shelf that is gone, or never had it, is as good as done. */
    public function detachBookFromShelf(int $shelfId, int $bookId): void
    {
        $shelf = $this->get('shelves', $shelfId);
        $books = array_map(
            static fn(mixed $book): int => is_array($book) ? (int)($book['id'] ?? 0) : (int)$book,
            (array)($shelf['books'] ?? [])
        );
        if ($shelf === null || !in_array($bookId, $books, true)) {
            return;
        }
        $this->call('PUT', '/shelves/' . $shelfId, [
            'name' => (string)($shelf['name'] ?? ''),
            'books' => array_values(array_filter($books, static fn(int $id): bool => $id > 0 && $id !== $bookId)),
        ]);
    }

    /* ---------------------------------------------------------------- books */

    /** @return array<string,mixed>|null */
    public function getBook(int $id): ?array
    {
        return $this->get('books', $id);
    }

    /** The newest books of exactly this name. @return array<int,array<string,mixed>> */
    public function booksNamed(string $name): array
    {
        $data = $this->call('GET', '/books?count=20&sort=-id&filter[name]=' . rawurlencode($name));
        return array_values(array_filter((array)($data['data'] ?? []), 'is_array'));
    }

    /** @param array<int,array{name:string,value:string}> $tags @return array<string,mixed> */
    public function createBook(string $name, string $descriptionHtml, array $tags): array
    {
        return $this->call('POST', '/books', ['name' => $name, 'description_html' => $descriptionHtml, 'tags' => $tags]);
    }

    /** @param array<int,array{name:string,value:string}> $tags @return array<string,mixed> */
    public function updateBook(int $id, string $name, string $descriptionHtml, array $tags): array
    {
        return $this->call('PUT', '/books/' . $id, ['name' => $name, 'description_html' => $descriptionHtml, 'tags' => $tags]);
    }

    /* ------------------------------------------------------------- chapters */

    /** @return array<string,mixed>|null */
    public function getChapter(int $id): ?array
    {
        return $this->get('chapters', $id);
    }

    /** @param array<int,array{name:string,value:string}> $tags @return array<string,mixed> */
    public function createChapter(int $bookId, string $name, string $descriptionHtml, int $priority, array $tags): array
    {
        return $this->call('POST', '/chapters', [
            'book_id' => $bookId,
            'name' => $name,
            'description_html' => $descriptionHtml,
            'priority' => $priority,
            'tags' => $tags,
        ]);
    }

    /** @param array<int,array{name:string,value:string}> $tags @return array<string,mixed> */
    public function updateChapter(int $id, string $name, string $descriptionHtml, int $priority, array $tags): array
    {
        return $this->call('PUT', '/chapters/' . $id, [
            'name' => $name,
            'description_html' => $descriptionHtml,
            'priority' => $priority,
            'tags' => $tags,
        ]);
    }

    /**
     * Puts a chapter at its place, and into its book when `$bookId` is given,
     * without touching what it says. See movePage().
     *
     * @return array<string,mixed>
     */
    public function moveChapter(int $id, int $priority, ?int $bookId = null): array
    {
        return $this->call('PUT', '/chapters/' . $id, ['priority' => $priority]
            + ($bookId !== null ? ['book_id' => $bookId] : []));
    }

    /* ---------------------------------------------------------------- pages */

    /** @return array<string,mixed>|null */
    public function getPage(int $id): ?array
    {
        return $this->get('pages', $id);
    }

    /** @param array<int,array{name:string,value:string}> $tags @return array<string,mixed> */
    public function createPage(int $chapterId, string $name, string $markdown, int $priority, array $tags): array
    {
        return $this->call('POST', '/pages', [
            'chapter_id' => $chapterId,
            'name' => $name,
            'markdown' => $markdown,
            'priority' => $priority,
            'tags' => $tags,
        ]);
    }

    /**
     * Updates a page in place, and moves it when `$chapterId` is given.
     *
     * BookStack reads a `chapter_id` in an update as "move the page there",
     * and checks the right to delete the page before it does - so it is only
     * sent when the page really is in the wrong chapter, never as a matter of
     * course.
     *
     * @param array<int,array{name:string,value:string}> $tags
     * @return array<string,mixed>
     */
    public function updatePage(int $id, string $name, string $markdown, int $priority, array $tags, ?int $chapterId = null): array
    {
        return $this->call('PUT', '/pages/' . $id, [
            'name' => $name,
            'markdown' => $markdown,
            'priority' => $priority,
            'tags' => $tags,
        ] + ($chapterId !== null ? ['chapter_id' => $chapterId] : []));
    }

    /**
     * Puts a page at its place, and into its chapter when `$chapterId` is given.
     *
     * Only the place is sent. BookStack leaves every field an update does not
     * name as it is, so a correction somebody made to the text in the wiki
     * survives the outline being reordered.
     *
     * @return array<string,mixed>
     */
    public function movePage(int $id, int $priority, ?int $chapterId = null): array
    {
        return $this->call('PUT', '/pages/' . $id, ['priority' => $priority]
            + ($chapterId !== null ? ['chapter_id' => $chapterId] : []));
    }

    /* -------------------------------------------------------------- linking */

    public function bookUrl(string $bookSlug): string
    {
        return $bookSlug === '' ? '' : $this->baseUrl . '/books/' . rawurlencode($bookSlug);
    }

    public function chapterUrl(string $bookSlug, string $chapterSlug): string
    {
        return ($bookSlug === '' || $chapterSlug === '')
            ? ''
            : $this->baseUrl . '/books/' . rawurlencode($bookSlug) . '/chapter/' . rawurlencode($chapterSlug);
    }

    public function pageUrl(string $bookSlug, string $pageSlug): string
    {
        return ($bookSlug === '' || $pageSlug === '')
            ? ''
            : $this->baseUrl . '/books/' . rawurlencode($bookSlug) . '/page/' . rawurlencode($pageSlug);
    }

    /* ------------------------------------------------------------ internals */

    private function assertConfigured(string $name): void
    {
        if ($this->baseUrl === '' || preg_match('#^https?://#i', $this->baseUrl) !== 1) {
            throw HttpException::unprocessable(
                'The BookStack instance "' . $name . '" needs a base URL starting with http:// or https://.'
            );
        }
        if ($this->tokenId === '' || $this->tokenSecret === '') {
            throw HttpException::unprocessable('The BookStack instance "' . $name . '" is missing its API token id or secret.');
        }
    }

    /** @return array<string,string> */
    private function headers(): array
    {
        return ['Authorization' => 'Token ' . $this->tokenId . ':' . $this->tokenSecret];
    }

    /*
     * The two methods below are the whole of the wire, and they are protected
     * rather than private so that a test can stand a wiki in memory behind
     * them: the publisher's promise that a book is never created twice is
     * only worth testing against a BookStack that can fail half way.
     */

    /** @return array<string,mixed>|null null only on a genuine 404. */
    protected function get(string $type, int $id): ?array
    {
        $res = $this->send('GET', '/' . $type . '/' . $id, null);
        if ($res->status === 404) {
            return null;
        }
        if ($res->status === 429) {
            throw self::rateLimited('GET /' . $type . '/' . $id, $res);
        }
        if (!$res->ok()) {
            throw HttpException::badRequest(
                'Could not verify ' . $type . ' #' . $id . ' in BookStack (HTTP ' . $res->status
                . ($res->error !== '' ? ', ' . $res->error : '') . ') – aborting to avoid duplicates.',
                $res->trouble(),
            );
        }
        return self::bodyOf($res);
    }

    /** @return array<string,mixed> */
    protected function call(string $method, string $path, mixed $payload = null): array
    {
        $res = $this->send($method, $path, $payload);
        if ($res->status === 429) {
            throw self::rateLimited($method . ' ' . $path, $res);
        }
        if (!$res->ok()) {
            // BookStack's own words when it gave any - a validation message is
            // what makes a refused page fixable - and never the raw body, which
            // for a base URL pointed at the wrong thing is somebody else's page.
            // A 404 and a 422 keep their status: the item is not there, or
            // what it was to go into is not.
            throw new HttpException(
                'BookStack ' . $method . ' ' . $path . ' failed (HTTP ' . $res->status . '): ' . $res->errorMessage()
                . self::validationDetails($res),
                in_array($res->status, [404, 422], true) ? $res->status : 400,
                $res->trouble(),
            );
        }
        return self::bodyOf($res);
    }

    /**
     * What BookStack answered, or a refusal when it was not BookStack.
     *
     * Its API answers everything with JSON. A sign-in page, a parked domain and
     * an empty body all come with a friendly 200 as well, and taking that for
     * success marked pages as published that had never reached the wiki.
     *
     * @return array<string,mixed>
     */
    private static function bodyOf(HttpResult $res): array
    {
        if (!is_array($res->data)) {
            throw HttpException::badRequest(
                'BookStack\'s address answered, but not as BookStack\'s API does. ' . $res->errorMessage()
                . ' Nothing was recorded as published. Check the base URL of the instance in the profile, and whether '
                . 'something in front of the wiki asks for a sign-in.'
            );
        }
        return $res->data;
    }

    /* ------------------------------------------------------- rate limiting */

    /**
     * Seconds to wait before each retry of a request BookStack refused for
     * load: answered 429 (its API rate limit, 180 requests a minute per user
     * unless the administrator changed it) or 503 (an instance in maintenance
     * mode, or a proxy in front of one that is busy).
     *
     * These are the fallback. BookStack says exactly how long to wait, in a
     * Retry-After header, and what it says is waited instead - see waitFor().
     * The list is what is left when the answer does not say: a proxy that
     * stripped the header, a 503 from something that is not BookStack. It
     * covers a one-minute window, and its length is also how many times one
     * request is asked again at most, whoever chose the waits.
     */
    private const RETRY_WAITS = [3, 7, 15, 30];

    /**
     * The most time one request spends waiting to be retried, all told. A
     * retry that would start later than this is not made, and the refusal is
     * reported instead. Public because the task lease has to cover it.
     */
    public const RETRY_SECONDS = 60;

    /** The budget of the push this client is working for, if it has one. */
    private ?PublishBudget $budget = null;

    /**
     * Ties every request to the budget of the push it belongs to.
     *
     * Two things follow. The claim on the work is kept alive before each
     * request rather than only between items - see PublishBudget::keepAlive().
     * And a rate limit is only waited out while the budget's deadline allows:
     * a push the scheduler works has a slice of a tick, and spending the end of
     * it asleep would only carry the rest past the time the host allows. Past
     * the deadline a refusal is reported straight away, and a task reads that
     * 429 as "carry on next tick", not as a failure.
     */
    public function within(?PublishBudget $budget): void
    {
        $this->budget = $budget;
    }

    /** How long one request may take, connecting included, for whoever has to wait for it. */
    public static function requestSeconds(): int
    {
        return max(15, Config::int('app.bookstack_timeout_seconds', 240))
            + max(5, Config::int('app.connect_timeout_seconds', 30));
    }

    /**
     * One request, with BookStack's rate limit waited out.
     *
     * Every 429 used to fail the wiki outright, which on a course of a few
     * hundred pages is not an accident but a certainty: the default limit is
     * three requests a second and a push makes two per page. Waiting as long as
     * the wiki says and asking again is what the limit is asking for.
     */
    private function send(string $method, string $path, mixed $payload): HttpResult
    {
        $started = $this->clock();
        $deadline = $this->budget?->deadline();
        $this->budget?->keepAlive();
        $res = $this->request($method, $path, $payload);

        foreach (self::RETRY_WAITS as $fallback) {
            if ($res->status !== 429 && $res->status !== 503) {
                break;
            }
            $wait = self::waitFor($res, $fallback);
            $now = $this->clock();
            if ($now - $started + $wait > self::RETRY_SECONDS || ($deadline !== null && $now + $wait >= $deadline)) {
                break;
            }
            $this->pause($wait);
            $this->budget?->keepAlive();
            $res = $this->request($method, $path, $payload);
        }

        return $res;
    }

    /**
     * How long to wait before asking again: what the refusal said, or else the
     * fixed backoff for this attempt.
     *
     * Retry-After is the wiki's own answer - for its rate limit, the seconds
     * until the minute it counts in is over - and worth more than any guess:
     * a wait shorter than that only draws the same refusal and spends one more
     * request of the allowance doing it, and one longer is time the push did
     * not need to lose. It is not shortened to fit, either. A wait that would
     * run past this request's minute or the slice's deadline is not made at
     * all, the refusal is reported at once, and a task comes back next tick -
     * rather than asking early to be told no again.
     *
     * At least a second, though: a "0", or a date already past, would
     * otherwise send the retries straight after each other at a wiki that has
     * just said it is overloaded.
     */
    private static function waitFor(HttpResult $res, int $fallback): int
    {
        $asked = $res->retryAfter();
        return $asked === null ? $fallback : max(1, $asked);
    }

    /**
     * The wire itself, the wait between two attempts and the clock that wait
     * is measured on: protected so that a test can answer 429 on cue, not
     * actually sleep, and still have the time it did not spend count.
     */
    protected function request(string $method, string $path, mixed $payload): HttpResult
    {
        return Http::json($method, $this->baseUrl . '/api' . $path, $this->headers(), $payload, $this->timeout);
    }

    protected function pause(int $seconds): void
    {
        sleep($seconds);
    }

    protected function clock(): float
    {
        return microtime(true);
    }

    /**
     * A rate limit that outlasted the waiting, as the status it is.
     *
     * 429 rather than the 400 every other refusal from a wiki becomes, so that
     * a task can tell "come back in a minute" from "something is wrong": the
     * first is put off to the next tick without counting as a failed attempt,
     * the second is retried with a backoff and eventually given up on.
     */
    private static function rateLimited(string $what, HttpResult $res): HttpException
    {
        return new HttpException(
            'BookStack is rate limiting CourseForge (HTTP 429 on ' . $what . '). Its API allows a fixed number of '
            . 'requests a minute; the publish carries on from here once the minute has passed.',
            429,
            $res->trouble(),
        );
    }

    /**
     * What a 422 says about each field, flattened onto the end of the message.
     *
     * BookStack answers a refused write with a general sentence - "The given
     * data was invalid." - and the reasons underneath it in
     * `error.validation`, field by field. The sentence alone tells nobody which
     * of the name, the text or the tags was the problem.
     */
    private static function validationDetails(HttpResult $res): string
    {
        $validation = is_array($res->data) && is_array($res->data['error']['validation'] ?? null)
            ? $res->data['error']['validation']
            : null;
        if ($validation === null) {
            return '';
        }

        $parts = [];
        foreach ($validation as $field => $messages) {
            foreach ((array)$messages as $message) {
                if (is_scalar($message) && trim((string)$message) !== '') {
                    $parts[] = $field . ': ' . trim((string)$message);
                }
            }
        }
        if ($parts === []) {
            return '';
        }

        return ' - ' . mb_substr(implode('; ', array_slice($parts, 0, 10)), 0, 600);
    }
}
