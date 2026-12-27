<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Saving a page that somebody else has written in the meantime.
 *
 * A page is changed from several sides at once: the editor in one tab, a
 * background run, a connected client, a second tab. The editor used to send
 * everything it held, so correcting the title of a page that a run had written
 * since put the empty text from before back over it.
 */

use CourseForge\Api\PageController;
use CourseForge\Api\ProjectController;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Projects;
use CourseForge\Security\Actor;
use CourseForge\Support\HttpException;
use CourseForge\Support\Request;

/** @param array<string,mixed> $body @param array<string,string> $params */
function esRequest(array $body, array $params = []): Request
{
    $class = new ReflectionClass(Request::class);
    $request = $class->newInstanceWithoutConstructor();
    foreach (['method' => 'PUT', 'path' => 'projects', 'body' => $body, 'params' => $params] as $key => $value) {
        $class->getProperty($key)->setValue($request, $value);
    }
    return $request;
}

/** @return array{0:Actor,1:int,2:int} the owner, the course and its only page */
function esCourse(string $owner): array
{
    $project = Projects::create($owner, 'C', 'T', null);
    Projects::applyStructure($project, "# T\n\nB.\n\n1. One\n   C.\n   1. Page\n      scope");
    $page = Pages::outline((int)$project['id'])[0];
    return [Actor::make($owner, $owner, Actor::ROLE_USER), (int)$project['id'], (int)$page['id']];
}

test('a save based on a text that is no longer the stored one is refused, and changes nothing', static function (): void {
    [$me, $project, $page] = esCourse('es-conflict');
    $params = ['id' => (string)$project, 'pageId' => (string)$page];
    $opened = Pages::detail($project, $page)['content_hash'];
    Pages::update($page, ['content' => 'Written by a run.', 'status' => 'generated']);

    $e = raises(static fn() => PageController::update(esRequest(['content' => 'Mine.', 'title' => 'Renamed', 'content_hash' => $opened], $params), $me), 'a stale save');
    ok($e instanceof HttpException && $e->status() === 409 && $e->extra() === ['conflict' => true], 'a conflict, said as one');
    same(['Written by a run.', 'Page'], [Pages::require($project, $page)['content'], Pages::require($project, $page)['title']], 'neither the text nor the title of it');

    $saved = PageController::update(esRequest(['title' => 'Renamed'], $params), $me)['page'];
    same(['Renamed', 'Written by a run.'], [$saved['title'], $saved['content']], 'a title alone leaves the text alone');

    $saved = PageController::update(esRequest(['content' => 'Both.', 'content_hash' => $saved['content_hash']], $params), $me)['page'];
    same('Both.', $saved['content'], 'a save of the text that was read goes through');
    $saved = PageController::update(esRequest(['content' => 'On purpose.'], $params), $me)['page'];
    same('On purpose.', $saved['content'], 'and so does one that names no text, which is how it is overwritten');
});

test('a course is created whole or not at all', static function (): void {
    [$me] = esCourse('es-create');
    $before = count(Projects::all('es-create'));
    raises(static fn() => ProjectController::create(esRequest(['name' => 'N', 'topic' => 'T', 'quality_level' => 'superb']), $me), 'a level that does not exist');
    same($before, count(Projects::all('es-create')), 'is no course');
    $made = ProjectController::create(esRequest(['name' => 'N', 'topic' => 'T', 'quality_level' => 'lean']), $me)['project'];
    same('lean', $made['details']['own']['params']['quality_level'], 'and one that does is chosen');
});
