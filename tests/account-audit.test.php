<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Who gets in, and who is out.
 *
 * What a review of the accounts found: a door anybody can knock at that wrote
 * down whatever it was handed, sessions and invites that outlived the reason
 * they existed for, and locks that let go too early or shut out the owner.
 */

use CourseForge\Api\SessionController;
use CourseForge\Api\SetupController;
use CourseForge\Api\UserController;
use CourseForge\Mcp\Tools;
use CourseForge\Security\Actor;
use CourseForge\Security\Auth;
use CourseForge\Security\Invite;
use CourseForge\Security\LoginThrottle;
use CourseForge\Security\Users;
use CourseForge\Support\Audit;
use CourseForge\Support\Config;
use CourseForge\Support\Db;
use CourseForge\Support\HttpException;
use CourseForge\Support\Request;

/** @param array<string,mixed> $body @param array<string,string> $params */
function aaRequest(array $body, array $params = [], string $method = 'POST'): Request
{
    $class = new ReflectionClass(Request::class);
    $request = $class->newInstanceWithoutConstructor();
    foreach (['method' => $method, 'path' => 'x', 'body' => $body, 'params' => $params] as $key => $value) {
        $class->getProperty($key)->setValue($request, $value);
    }
    return $request;
}

function aaUser(string $name, string $role = 'user'): Actor
{
    if (Users::find($name) === null) {
        Users::create($name, 'A-Passw0rd-' . $name, $role, $name);
    }
    return Actor::make($name, $name, $role);
}

/** Signs in and hands back the browser's session, so that several can be open at once. @return array<string,mixed> */
function aaSignIn(string $name, string $password): array
{
    $_SESSION = [];
    Auth::establish(Users::verify($name, $password) ?? throw new RuntimeException('wrong password for ' . $name));
    return $_SESSION;
}

/** @param array<string,mixed> $session */
function aaIsIn(array $session): bool
{
    $_SESSION = $session;
    return Auth::current() !== null;
}

test('a name longer than any name writes nothing down', static function (): void {
    $rows = static fn(): array => array_map(static fn(string $t): int => (int)Db::row('SELECT COUNT(*) AS n FROM ' . $t)['n'], ['login_attempts', 'audit_log']);
    $before = $rows();
    $result = Auth::login(str_repeat('x', 300000), 'whatever');
    same([false, true, 'The user name or the password is wrong.'], [$result['ok'], $result['throttled'], $result['error']], 'refused, and kept out of the audit');
    same($before, $rows(), 'and no row holds it');

    Audit::record(str_repeat('a', 5000), 'x.test', str_repeat('b', 5000));
    $row = Db::row("SELECT * FROM audit_log WHERE action = 'x.test'");
    same([200, 500], [strlen((string)$row['actor']), strlen((string)$row['subject'])], 'a line of the audit has a size');

    aaUser('aa-name');
    $e = raises(static fn() => Users::setDisplayName('aa-name', str_repeat('n', 121)), 'a display name of 121 characters');
    ok($e instanceof HttpException && $e->status() === 422, 'is refused with a reason');
});

test('a new password ends every session, and leaves whoever chose it signed in', static function (): void {
    $me = aaUser('aa-pass');
    $intruder = aaSignIn('aa-pass', 'A-Passw0rd-aa-pass');
    $mine = aaSignIn('aa-pass', 'A-Passw0rd-aa-pass');
    ok(aaIsIn($intruder) && aaIsIn($mine), 'two browsers are in');

    $_SESSION = $mine;
    SessionController::changePassword(aaRequest(['old' => 'A-Passw0rd-aa-pass', 'new' => 'Another-Passw0rd-1']), $me);
    $mine = $_SESSION;
    same([false, true], [aaIsIn($intruder), aaIsIn($mine)], 'the other browser is out, this one is not');

    Users::setPassword('aa-pass', 'Third-Passw0rd-1');
    ok(!aaIsIn($mine), 'a reset by an administrator ends all of them');
    Users::changePassword('aa-pass', 'Third-Passw0rd-1', 'Fourth-Passw0rd-1');
    ok(!aaIsIn($intruder) && !aaIsIn($mine), 'and none comes back with the next password');

    $again = aaSignIn('aa-pass', 'Fourth-Passw0rd-1');
    Users::setDisabled('aa-pass', true);
    Users::setDisabled('aa-pass', false);
    ok(!aaIsIn($again), 'switched off and on again means signing in again');

    $row = Users::create('aa-old', 'A-Passw0rd-aa-old', 'user', '');
    ok(aaIsIn(['user' => 'aa-old', 'uid' => $row['id']]), 'a session of an older release goes on');
});

test('an invite does not outlive the rights of whoever issued it', static function (): void {
    aaUser('aa-boss', 'admin');
    foreach (['delete', 'demote', 'disable'] as $end) {
        $name = 'aa-mallory-' . $end;
        aaUser($name, 'admin');
        $code = Invite::issue('admin', 24, $name, 5, '')['code'];
        $other = Invite::issue('user', 24, 'aa-boss', 1, '')['code'];
        ok(Invite::verify($code)['issued_by'] === $name, 'open at first');
        match ($end) {
            'delete' => Users::delete($name, 'delete'),
            'demote' => Users::setRole($name, 'user'),
            'disable' => Users::setDisabled($name, true),
        };
        raises(static fn() => Invite::verify($code), $end . ': the code');
        ok(Invite::verify($other)['issued_by'] === 'aa-boss', $end . ': somebody else\'s stays open');
        Invite::revokeAll();
    }
    Db::run("DELETE FROM users WHERE username LIKE 'aa-mallory-%'");
});

test('a change to an account is made as a whole or not at all', static function (): void {
    $me = aaUser('aa-admin', 'admin');
    aaUser('aa-plain');
    $id = (string)Users::find('aa-plain')['id'];
    raises(static fn() => UserController::update(aaRequest(['role' => 'admin', 'password' => 'short'], ['id' => $id], 'PUT'), $me), 'a password that is too short');
    same('user', (string)Users::find('aa-plain')['role'], 'and the role is what it was');
    raises(static fn() => Tools::call($me, 'update_user', ['username' => 'aa-plain', 'role' => 'admin', 'password' => 'short']), 'the same over MCP');
    same('user', (string)Users::find('aa-plain')['role'], 'the same there');

    $own = (string)Users::find('aa-admin')['id'];
    ok(str_contains(raises(static fn() => UserController::update(aaRequest(['password' => 'My-Own-Passw0rd-1'], ['id' => $own], 'PUT'), $me), 'your own password from the list')->getMessage(), 'current one'), 'goes where the old one is asked for');
    raises(static fn() => Tools::call($me, 'update_user', ['username' => 'aa-admin', 'password' => 'My-Own-Passw0rd-1']), 'and over MCP');
    ok(Users::verify('aa-admin', 'A-Passw0rd-aa-admin') !== null, 'which is unchanged');
});

test('a lockout lasts as long as it says', static function (): void {
    Db::run('DELETE FROM login_attempts');
    Config::set('security.lockout_minutes', 60);
    Config::set('security.attempt_window_minutes', 15);
    try {
        aaUser('aa-locked');
        foreach ([20, 19, 18, 17, 16] as $ago) {
            Db::run('INSERT INTO login_attempts (ip, username, ok, ts) VALUES (?,?,0,?)', ['9.9.9.9', 'aa-locked', time() - $ago * 60]);
        }
        $left = LoginThrottle::lockoutRemaining('8.8.8.8', 'aa-locked');
        ok($left > 43 * 60 && $left <= 44 * 60, 'an hour after the last one, though the window is fifteen minutes: ' . $left);
        Db::run('UPDATE login_attempts SET ts = ts - 2700');
        same(0, LoginThrottle::lockoutRemaining('8.8.8.8', 'aa-locked'), 'and then it is over');
        Db::run('DELETE FROM login_attempts');
        foreach ([40, 30, 20, 10, 1] as $ago) {
            Db::run('INSERT INTO login_attempts (ip, username, ok, ts) VALUES (?,?,0,?)', ['9.9.9.9', 'aa-locked', time() - $ago * 60]);
        }
        same(0, LoginThrottle::lockoutRemaining('8.8.8.8', 'aa-locked'), 'five failures spread over an hour are not five in fifteen minutes');
    } finally {
        Config::reset('security.lockout_minutes');
        Config::reset('security.attempt_window_minutes');
        Db::run('DELETE FROM login_attempts');
    }
});

test('guesses from a shared address do not shut out who belongs there', static function (): void {
    $was = $_SERVER['REMOTE_ADDR'] ?? null;
    $_SERVER['REMOTE_ADDR'] = '172.17.0.1'; // what every visitor has behind a Docker port
    try {
        aaUser('aa-owner');
        $_SESSION = [];
        ok(Auth::login('aa-owner', 'A-Passw0rd-aa-owner')['ok'], 'the owner signs in');
        for ($i = 0; $i < 22; $i++) {
            Auth::login('nobody-' . $i, 'x');
        }
        ok(!Auth::login('aa-boss', 'A-Passw0rd-aa-boss')['ok'], 'the address is locked for a name it does not know');
        ok(Auth::login('aa-owner', 'A-Passw0rd-aa-owner')['ok'], 'not for the one that belongs there');
        for ($i = 0; $i < 20; $i++) {
            LoginThrottle::record('172.17.0.1', 'aa-owner', false);
        }
        $result = Auth::login('aa-owner', 'A-Passw0rd-aa-owner');
        ok(!$result['ok'] && $result['locked_for'] > 0, 'whose own failures there are counted all the same');

        // The holder of an invite shares that address too.
        $code = Invite::issue('user', 24, 'aa-boss', 1, '')['code'];
        $e = raises(static fn() => SetupController::redeem(aaRequest(['invite_code' => 'WRONG', 'username' => 'aa-guest', 'password' => 'A-Passw0rd-guest']), null), 'a wrong code');
        ok(str_contains($e->getMessage(), 'Too many'), 'meets the lock');
        $_SESSION = [];
        SetupController::redeem(aaRequest(['invite_code' => $code, 'username' => 'aa-guest', 'password' => 'A-Passw0rd-guest']), null);
        ok(Users::find('aa-guest') !== null, 'the right one does not');
    } finally {
        $_SESSION = [];
        Db::run('DELETE FROM login_attempts');
        if ($was === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $was;
        }
    }
});

// The rules about the last administrator are tested elsewhere, by counting them.
Db::run("DELETE FROM users WHERE username LIKE 'aa-%'");
