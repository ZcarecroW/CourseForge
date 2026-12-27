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
use CourseForge\Api\ProfileController;
use CourseForge\Api\ProjectController;
use CourseForge\Api\PublishController;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Publish\Targets;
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

/** A profile with one AI account that names no address, and two wikis. */
function esProfile(string $owner): int
{
    return (int)Profiles::create($owner, 'Mine', array_replace(Profiles::defaults(), [
        'ai' => [['id' => 'a1', 'name' => 'A', 'kind' => 'anthropic', 'base_url' => '', 'api_key' => 'key-of-the-first']],
        'models' => ['page' => ['ai_id' => 'a1', 'model' => 'm', 'temperature' => 0.4]],
        'bookstack' => [
            ['id' => 'one', 'name' => 'One', 'base_url' => 'https://one.test', 'token_id' => 'a', 'token_secret' => 'secret-of-one'],
            ['id' => 'two', 'name' => 'Two', 'base_url' => 'https://two.test', 'token_id' => 'a', 'token_secret' => 'secret-of-two'],
        ],
    ]))['id'];
}

test('a profile saved from a screen that is behind is refused, and changes nothing', static function (): void {
    $me = Actor::make('es-profile', 'es-profile', Actor::ROLE_USER);
    $id = esProfile('es-profile');
    $params = ['id' => (string)$id];
    $opened = Profiles::redact(Profiles::require('es-profile', $id));

    $other = ProfileController::update(esRequest(['data' => ['language' => 'French'] + $opened['data'], 'revision' => $opened['revision']], $params), $me)['profile'];
    same('French', $other['data']['language'], 'the first of two saves goes through');
    ok($other['revision'] !== $opened['revision'], 'and what it leaves is another state');

    $e = raises(static fn() => ProfileController::update(esRequest(['data' => ['concurrency' => 5] + $opened['data'], 'revision' => $opened['revision']], $params), $me), 'the second one');
    ok($e instanceof HttpException && $e->status() === 409 && $e->extra() === ['conflict' => true], 'is a conflict, said as one');
    same(['French', 2], [Profiles::data('es-profile', $id)['language'], Profiles::data('es-profile', $id)['concurrency']], 'and undoes nothing');

    $mine = ProfileController::update(esRequest(['data' => ['concurrency' => 5] + $opened['data']], $params), $me)['profile'];
    same(5, $mine['data']['concurrency'], 'a save that names no state is how it is overwritten on purpose');
});

test('what the probe finds out about an account is no change to its profile', static function (): void {
    $profile = Profiles::require('es-profile', (int)Profiles::names('es-profile')[0]['id']);
    $before = Profiles::revision($profile);
    $profile['data']['ai'][0]['batch_probe'] = ['result' => 'yes', 'at' => 1];
    same($before, Profiles::revision($profile), 'the editor open on it is not told that somebody else changed it');
});

test('a key stays with the company it was entered for', static function (): void {
    $id = esProfile('es-key');
    $data = Profiles::redact(Profiles::require('es-key', $id))['data'];

    $same = Profiles::update('es-key', $id, 'Mine', $data);
    same('key-of-the-first', $same['data']['ai'][0]['api_key'], 'a save that does not show it keeps it');

    $data['ai'][0]['kind'] = 'openai';
    $moved = Profiles::update('es-key', $id, 'Mine', $data);
    same('', $moved['data']['ai'][0]['api_key'], 'another provider is another address, also when neither names one');
    same('secret-of-one', $moved['data']['bookstack'][0]['token_secret'], 'and the wikis beside it keep theirs');
});

test('an emptied temperature is the usual one, not the coldest', static function (): void {
    $id = esProfile('es-heat');
    $data = Profiles::redact(Profiles::require('es-heat', $id))['data'];
    $stored = static function (mixed $value) use ($id, $data): float {
        $data['models']['page']['temperature'] = $value;
        return Profiles::update('es-heat', $id, 'Mine', $data)['data']['models']['page']['temperature'];
    };
    same([0.7, 0.7, 0.0, 1.5, 2.0], [$stored(''), $stored(null), $stored(0), $stored('1.5'), $stored(9)], 'emptied, absent, zero, as text, too much');
});

test('an outline edited from an older one is refused, and says what is stored now', static function (): void {
    [$me, $id] = esCourse('es-outline');
    $params = ['id' => (string)$id];
    $base = Projects::tree('es-outline', $id)['structure_md'];
    $apply = static fn(string $markdown, array $more = []): array => ProjectController::applyStructure(
        esRequest(['structure_md' => $markdown, 'confirm_removals' => true] + $more, $params),
        $me
    );

    $theirs = $apply($base . "\n2. Added elsewhere\n   1. New page\n", ['base' => $base])['project'];
    same(['One', 'Added elsewhere'], array_column($theirs['chapters'], 'title'), 'the first of two');

    $e = raises(static fn() => $apply($base . "\n2. Mine\n   1. Another page\n", ['base' => $base]), 'the second');
    ok($e instanceof HttpException && $e->status() === 409 && $e->extra()['conflict'] === true, 'is a conflict');
    same($theirs['structure_md'], $e->extra()['structure_md'], 'and carries the outline that is stored');
    same(['One', 'Added elsewhere'], array_column(Projects::tree('es-outline', $id)['chapters'], 'title'), 'which stands');

    $apply($theirs['structure_md'], ['base' => str_replace("\n", "\r\n", $theirs['structure_md'])]);
    $mine = $apply($base)['project'];
    same(['One'], array_column($mine['chapters'], 'title'), 'without a base it is applied, which is how it is overwritten');
});

test('destinations saved from a screen that never saw one of them do not remove it', static function (): void {
    $me = Actor::make('es-wikis', 'es-wikis', Actor::ROLE_USER);
    $profile = esProfile('es-wikis');
    $id = (int)Projects::create('es-wikis', 'C', 'T', $profile)['id'];
    $save = static fn(array $wikis, array $more = []): array => PublishController::saveTargets(
        esRequest(['targets' => array_map(static fn(string $wiki): array => ['instance_id' => $wiki, 'enabled' => true], $wikis)] + $more, ['id' => (string)$id]),
        $me
    );
    $stored = static fn(): array => array_column(Targets::all($id), 'instance_id');

    $save(['one'], ['known' => []]);
    $save(['one', 'two'], ['known' => ['one']]);
    $e = raises(static fn() => $save(['one'], ['known' => ['one']]), 'a list from before the second');
    ok($e instanceof HttpException && $e->status() === 409 && $e->extra() === ['conflict' => true], 'is a conflict');
    same(['one', 'two'], $stored(), 'and both are still there, with the books they know');

    $save(['one'], ['known' => ['one', 'two']]);
    same(['one'], $stored(), 'a screen that did see it takes it off');
});

test('a course tells whose profile it is written with, and no secret of it', static function (): void {
    $profile = esProfile('es-card');
    esProfile('somebody-else');
    $id = (int)Projects::create('es-card', 'C', 'T', $profile)['id'];

    $tree = Projects::tree('es-card', $id);
    same([$profile, 'Mine'], [$tree['profile']['id'], $tree['profile']['name']], 'the one it has');
    same([['id' => $profile, 'name' => 'Mine']], $tree['profiles'], 'the ones it could have: those of its owner');
    same(['One', 'Two'], array_column($tree['profile']['data']['bookstack'], 'name'), 'its wikis by name');
    $said = (string)json_encode([$tree['profile'], $tree['profiles']]);
    ok(!str_contains($said, 'secret') && !str_contains($said, 'key'), 'and nothing of a key, not even whether there is one');
    same(['Mine'], array_column(Projects::all('es-card'), 'profile_name'), 'the list of courses names it too');

    Profiles::delete('es-card', $profile);
    $tree = Projects::tree('es-card', $id);
    same([null, []], [$tree['profile'], $tree['profiles']], 'and a deleted one is gone from both');
    same([''], array_column(Projects::all('es-card'), 'profile_name'), 'and from the list');
});
