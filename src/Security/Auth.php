<?php
declare(strict_types=1);

namespace CourseForge\Security;

use CourseForge\Support\Config;
use CourseForge\Support\HttpException;
use CourseForge\Support\Text;

/** Sign in, sign out and "who is asking?". */
final class Auth
{
    /**
     * The signed-in account, re-read from the database on every request.
     *
     * The session holds the row id and the user name, and the account is looked
     * up by the id. Role, display name and whether the account still exists are
     * read every time, so a demotion, a renamed display name or a deletion
     * takes effect at once instead of when the session happens to expire.
     *
     * The id is what the session is bound to, because a user name is not an
     * identity: it is deliberately recyclable. Deleting an account and creating
     * another with the same name is how a name is handed to a new person -
     * Users::delete even offers to hand the old content over with it - so a
     * session that outlived its account must not be able to reattach itself to
     * whoever is given that name next. Row ids are AUTOINCREMENT and are never
     * reissued, so such a session simply stops resolving.
     *
     * The name is compared as well because it costs nothing: if the two ever
     * disagree, something moved underneath this session and refusing is the
     * safe answer.
     */
    public static function current(): ?Actor
    {
        $username = trim((string)($_SESSION['user'] ?? ''));
        $id = (int)($_SESSION['uid'] ?? 0);
        if ($username === '' || $id <= 0) {
            return null;
        }

        $user = Users::byId($id);
        if ($user === null || (int)$user['disabled'] === 1) {
            return null;
        }
        if (strcasecmp((string)$user['username'], $username) !== 0) {
            return null;
        }
        // Signed in before the password was changed, or before the account was
        // switched off: that session ended with it. A session of an older
        // release carries no number, which reads as the one every account
        // starts on, so an update signs nobody out.
        if ((int)($_SESSION['epoch'] ?? 0) !== (int)($user['session_epoch'] ?? 0)) {
            return null;
        }

        return Actor::make(
            (string)$user['username'],
            (string)($user['display_name'] ?: $user['username']),
            (string)$user['role']
        );
    }

    public static function require(): Actor
    {
        $actor = self::current();
        if ($actor === null) {
            throw HttpException::unauthorized();
        }
        return $actor;
    }

    public static function requireAdmin(): Actor
    {
        $actor = self::require();
        $actor->requireAdmin();
        return $actor;
    }

    /**
     * `throttled` is true for an attempt the lockout refused before any
     * password was looked at. Those are counted in login_attempts already, and
     * the caller keeps them out of the audit log - see SessionController.
     *
     * @return array{ok:bool,error?:string,locked_for?:int,throttled?:bool,user?:array<string,mixed>}
     */
    public static function login(string $username, string $password): array
    {
        $ip = LoginThrottle::ip();
        $username = trim($username);

        // Longer than any name there can be, so there is nobody to look up and
        // nothing to write down: this is a door anybody can knock at, and what
        // is stored about a knock used to be as long as the caller liked.
        if (mb_strlen($username) > Users::MAX_USERNAME) {
            return ['ok' => false, 'error' => 'The user name or the password is wrong.', 'locked_for' => 0, 'throttled' => true];
        }

        // Claimed BEFORE the password is checked, and judged by what came
        // before it - both counters: this account being guessed at from
        // anywhere, and this address guessing at anything.
        //
        // password_verify is bcrypt and takes about a quarter of a second on
        // purpose. Counting afterwards meant every request that arrived inside
        // that window read the same pre-burst total, so all of them passed a
        // cap of five and all of them got a real guess - the cap counted
        // attempts that had FINISHED rather than attempts that had started.
        // Checking first and writing straight after narrowed that to the gap
        // between two statements, which a burst still fitted through at about
        // twice the cap. claim() writes first and counts only the attempts
        // ahead of this one, so the cap is exact. A success removes the row
        // again below, so an ordinary sign-in leaves nothing behind.
        $claim = LoginThrottle::claim($ip, $username);
        if ($claim['locked_for'] > 0) {
            return [
                'ok' => false,
                'error' => 'Too many failed attempts. Try again in ' . Text::count((int)ceil($claim['locked_for'] / 60), 'minute') . '.',
                'locked_for' => $claim['locked_for'],
                'throttled' => true,
            ];
        }

        try {
            $user = Users::verify($username, $password);
        } catch (HttpException $e) {
            // A disabled account is a real answer, not a throttled guess - but
            // the attempt is already recorded, which is correct: somebody is
            // still trying passwords at a name.
            return ['ok' => false, 'error' => $e->getMessage(), 'locked_for' => 0];
        }

        if ($user !== null) {
            // It was a real sign-in, so the row written above is not a failure.
            LoginThrottle::record($ip, $username, true);
        }

        if ($user === null) {
            $left = max(0, Config::int('security.max_login_attempts', 5) - LoginThrottle::failuresInWindow($ip, $username));
            return [
                'ok' => false,
                'error' => 'The user name or the password is wrong.' . ($left > 0 ? ' ' . Text::count($left, 'attempt') . ' left.' : ''),
                'locked_for' => LoginThrottle::lockoutRemaining($ip, $username),
            ];
        }

        self::establish($user);
        // Only this account's failures, and only from here: the whole point of
        // the throttle is that signing in as one account proves nothing about
        // the guesses somebody has been making at another.
        LoginThrottle::clear($ip, (string)$user['username']);

        return ['ok' => true, 'user' => self::describe()];
    }

    /**
     * Puts an account into the current session. Also used right after setup.
     *
     * Both halves of the identity go in: the row id, which is what current()
     * binds to, and the name, which is what everything else reads. A session
     * written by an older release carries no id and no longer resolves, so the
     * first request after an update asks for a sign-in - the right price for
     * not letting a session outlive the account it belongs to.
     *
     * @param array<string,mixed> $user a users row, or its public view
     */
    public static function establish(array $user): void
    {
        Session::regenerate();
        $_SESSION['user'] = (string)$user['username'];
        $_SESSION['uid'] = (int)$user['id'];
        // Read here rather than taken from the caller, whose copy may be the
        // public view, or from before the write that moved it on.
        $_SESSION['epoch'] = (int)(Users::byId((int)$user['id'])['session_epoch'] ?? 0);
        $_SESSION['last_seen'] = time();
    }

    /**
     * The signed-in account as the SPA wants it.
     *
     * @return array<string,mixed>|null
     */
    public static function describe(): ?array
    {
        $actor = self::current();
        if ($actor === null) {
            return null;
        }
        $view = $actor->toArray();
        $row = Users::find($actor->username);
        $view['must_change_password'] = $row !== null && (int)($row['must_change_password'] ?? 0) === 1;
        // Whether the guided tour has been seen. Zero - never - is what every
        // account carries before 5.2, so it is offered once to everybody.
        $view['tour_seen'] = $row !== null && (int)($row['tour_seen_at'] ?? 0) > 0;
        return $view;
    }

    /**
     * Whether this account has to choose a password before doing anything else.
     *
     * An administrator who creates an account, or resets somebody's password,
     * hands over a password that a second person has read - off a screen, out
     * of a chat window - so it is good for exactly one thing: signing in and
     * replacing itself. The flag is what says that has not happened yet, and
     * the front controller turns it into a refusal; the Vue app opens a dialog
     * over it, but a dialog is not a rule.
     */
    public static function passwordChangeDue(Actor $actor): bool
    {
        $row = Users::find($actor->username);
        return $row !== null && (int)($row['must_change_password'] ?? 0) === 1;
    }

    public static function logout(): void
    {
        Session::destroy();
    }
}
