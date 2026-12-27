<?php
declare(strict_types=1);

namespace CourseForge\Security;

use CourseForge\Support\Config;
use CourseForge\Support\Db;

/**
 * Login rate limiting, backed by the `login_attempts` table.
 *
 * Two different things need protecting here, so there are two counters rather
 * than one:
 *
 *   the account - failed attempts against one user name, from wherever they
 *                 came. This is the only thing standing between an
 *                 administrator's password and an online guess, and it has to
 *                 hold when the guesses arrive from a different address each
 *                 time, which is what a botnet is.
 *   the address - failed attempts from one address, against any account. This
 *                 is what stops one machine working through a list of names.
 *                 It is deliberately the looser of the two, because an address
 *                 is shared - an office behind NAT, a carrier-grade NAT range,
 *                 a VPN exit - and a cap of five there would let one colleague
 *                 mistyping their password lock out the whole building.
 *
 * Both caps are settings - `security.max_login_attempts` and
 * `security.max_address_attempts` - because how shared the address in front of
 * an installation is, is something only the person running it knows. What was
 * fixed in the code before was the *ratio* between them, which is the one part
 * of this an administrator could not see and had no way to reason about.
 *
 * And one exception to the second. Behind a reverse proxy, a Docker port or an
 * office router every visitor has the same address, and twenty guesses by
 * anybody shut the door on everybody. An account that has signed in from that
 * address within the last day is therefore judged by its own failures there
 * alone, against the looser cap it always had there: its owner gets in whatever
 * others are guessing at, and a guesser standing at the same address has no
 * more tries at this account than the address has at everything.
 *
 * A sign-in that succeeds clears the failures recorded for that account at that
 * address, and nothing else. Somebody proving they know tess's password is
 * evidence about tess and about nobody else: clearing the whole address, which
 * is what this used to do, let anyone holding any ordinary account reset the
 * counter at will and guess an administrator's password indefinitely.
 */
final class LoginThrottle
{
    public static function ip(): string
    {
        return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /**
     * Seconds left in the lockout, 0 when not locked.
     *
     * The account is locked while it is being guessed at from anywhere; the
     * address is locked while it is guessing at anything. Whichever has longer
     * to run is the answer. Called without a user name - by the signed-out
     * session view, which has nobody to ask about - it reports the address lock
     * alone, and so tells an anonymous caller nothing about any account.
     */
    public static function lockoutRemaining(?string $ip = null, string $username = '', int $before = 0): int
    {
        $ip ??= self::ip();
        $username = trim($username);
        $window = self::window();
        $lock = max(0, Config::int('security.lockout_minutes', 15)) * 60;
        $max = self::maxAttempts();
        $before = max(0, $before);

        // The account lock holds against every address - that is what makes
        // it a lock - except the addresses this account has actually signed
        // in from lately. Five wrong guesses from anywhere on the internet
        // must not be able to keep the real owner out of their own account
        // from their own desk, which is the denial of service the hard lock
        // otherwise hands to anybody who knows a user name. Nor may guesses at
        // other names from an address they have to share - see the class note.
        if ($username !== '' && self::trusted($ip, $username)) {
            return self::lockFor('ip = ? AND username = ? COLLATE NOCASE', [$ip, $username], self::maxAddressAttempts(), $window, $lock, $before);
        }
        $remaining = self::lockFor('ip = ?', [$ip], self::maxAddressAttempts(), $window, $lock, $before);
        if ($username !== '') {
            $remaining = max(
                $remaining,
                self::lockFor('username = ? COLLATE NOCASE', [$username], $max, $window, $lock, $before)
            );
        }
        return $remaining;
    }

    /**
     * Claims one attempt, and says whether it may go ahead.
     *
     * Asking "is this locked?" and then writing the attempt down is two steps,
     * and everything that arrives between them reads the same count. Writing
     * the row before the password was checked closed most of that window -
     * bcrypt is the slow part - but not all of it: forty requests sent at once
     * still all asked before any of them had written, and about twice the cap
     * got a real guess. So the order is reversed. The attempt is written
     * first, which hands it a place in line - row ids are AUTOINCREMENT and
     * SQLite writes one at a time, so the id is the order of arrival - and
     * then only the failures that arrived EARLIER are counted. However many
     * requests land together, exactly as many as the cap allows find room in
     * front of them.
     *
     * A refused attempt is taken back out. It never reached a password, so it
     * is not a guess, and counting it would let the lock run from the latest
     * knock at the door rather than from the latest guess - turning "fifteen
     * minutes" into "for as long as somebody keeps knocking".
     *
     * @return array{id:int,locked_for:int} locked_for > 0 means refused, and the row is already gone
     */
    public static function claim(string $ip, string $username): array
    {
        $id = self::record($ip, $username, false);
        $remaining = self::lockoutRemaining($ip, $username, $id);
        if ($remaining > 0) {
            Db::run('DELETE FROM login_attempts WHERE id = ?', [$id]);
        }
        return ['id' => $id, 'locked_for' => $remaining];
    }

    /** Takes back one attempt claimed above - a sign-in that turned out to be right. */
    public static function release(int $id): void
    {
        Db::run('DELETE FROM login_attempts WHERE id = ?', [$id]);
    }

    /**
     * Failures inside the window - for one account when a name is given, for
     * the address when it is not. This is what "3 attempt(s) left" counts.
     */
    public static function failuresInWindow(?string $ip = null, string $username = ''): int
    {
        $username = trim($username);
        [$where, $args] = $username !== ''
            ? ['username = ? COLLATE NOCASE', [$username]]
            : ['ip = ?', [$ip ?? self::ip()]];

        $row = Db::row(
            'SELECT COUNT(*) AS failures FROM login_attempts WHERE ' . $where . ' AND ok = 0 AND ts > ?',
            [...$args, time() - self::window()]
        );
        return (int)($row['failures'] ?? 0);
    }

    /** @return int the id of the row written, which is its place in line */
    public static function record(string $ip, string $username, bool $ok): int
    {
        Db::run(
            'INSERT INTO login_attempts (ip, username, ok, ts) VALUES (?,?,?,?)',
            [$ip, mb_substr(trim($username), 0, Users::MAX_USERNAME), $ok ? 1 : 0, time()]
        );
        $id = Db::lastId();
        // A day, or as long as a lockout can still be counted from: both of
        // its numbers may be set to a day each.
        $keep = max(86400, self::window() + max(0, Config::int('security.lockout_minutes', 15)) * 60);
        Db::run('DELETE FROM login_attempts WHERE ts < ?', [time() - $keep]);
        return $id;
    }

    /**
     * Forgets the failed attempts of one account at one address.
     *
     * Scoped to both on purpose: a success under one name says nothing about
     * the guesses made at another, and a success here says nothing about what
     * the same account is suffering somewhere else.
     */
    public static function clear(string $ip, string $username): void
    {
        $username = trim($username);
        if ($username === '') {
            return;
        }
        Db::run(
            'DELETE FROM login_attempts WHERE ip = ? AND username = ? COLLATE NOCASE AND ok = 0',
            [$ip, $username]
        );
    }

    /* -------------------------------------------------------------- helpers */

    /** Whether this address has signed in to this account in the last day. */
    private static function trusted(string $ip, string $username): bool
    {
        $row = Db::row(
            'SELECT COUNT(*) AS n FROM login_attempts WHERE ip = ? AND username = ? COLLATE NOCASE AND ok = 1 AND ts > ?',
            [$ip, $username, time() - 86400]
        );
        return (int)($row['n'] ?? 0) > 0;
    }

    private static function window(): int
    {
        return max(1, Config::int('security.attempt_window_minutes', 15)) * 60;
    }

    /** At least one: a cap of zero would lock every account out for ever. */
    private static function maxAttempts(): int
    {
        return max(1, Config::int('security.max_login_attempts', 5));
    }

    /**
     * The address cap, never below the account cap.
     *
     * The two are set independently and an administrator can put them the wrong
     * way round - raise the per-account figure to ten and leave the address at
     * five, and the address locks after five, which shuts the door on everybody
     * behind it before any single account has used the allowance the other
     * setting promises. The floor keeps the looser counter loose, which is the
     * whole reason there are two of them; the Settings screen says so where an
     * administrator will read it.
     */
    private static function maxAddressAttempts(): int
    {
        return max(self::maxAttempts(), Config::int('security.max_address_attempts', 20));
    }

    /**
     * The lockout one counter imposes: nothing until it is full, then
     * `lockout_minutes` measured from the most recent failure, so somebody who
     * keeps guessing keeps the door shut on themselves.
     *
     * The window is counted back from that most recent failure, not from now.
     * Counted from now, the failures that filled the counter slid out of it
     * while the lock was still on, and a lockout longer than the window ended
     * with the window: an hour that lasted fifteen minutes.
     *
     * $before, when given, counts only the rows written before that id - the
     * attempts that are ahead of the one asking. See claim().
     *
     * @param array<int,string> $args
     */
    private static function lockFor(string $where, array $args, int $max, int $window, int $lock, int $before = 0): int
    {
        $mine = 'FROM login_attempts WHERE ' . $where . ' AND ok = 0' . ($before > 0 ? ' AND id < ?' : '');
        $args = $before > 0 ? [...$args, $before] : $args;

        $last = (int)(Db::row('SELECT COALESCE(MAX(ts), 0) AS last ' . $mine, $args)['last'] ?? 0);
        $remaining = ($last + $lock) - time();
        if ($last === 0 || $remaining <= 0) {
            return 0;
        }
        $failures = (int)(Db::row('SELECT COUNT(*) AS n ' . $mine . ' AND ts > ?', [...$args, $last - $window])['n'] ?? 0);
        return $failures < $max ? 0 : $remaining;
    }
}
