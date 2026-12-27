<?php
declare(strict_types=1);

namespace CourseForge\Security;

use CourseForge\Support\Config;
use CourseForge\Support\DataDirectory;
use Error;
use Throwable;

/**
 * Session bootstrap and the CSRF token.
 *
 * The cookie is scoped to the install directory rather than the whole host, so
 * two CourseForge instances on one domain do not fight over it.
 */
final class Session
{
    /**
     * True when this PHP refuses to have its session settings changed at
     * runtime, and the session was started with the host's own instead.
     *
     * The PHP security release of 19 November 2026 (8.2.36, 8.3.37, 8.4.28,
     * 8.5.13, 8.6.0) made every runtime change to a session setting throw an
     * Error while `session.upload_progress.enabled` is on: session_name(),
     * session_set_cookie_params(), session_save_path(), ini_set('session.*')
     * - even behind an @. Those releases ship with it off; a host whose
     * php.ini or FPM pool switches it on explicitly turned this method's first
     * line into a 500 on every request. Diagnostics reports the setting and
     * says where to turn it off.
     */
    private static bool $frozen = false;

    public static function boot(): void
    {
        $lifetime = Config::int('security.session_lifetime_minutes', 480) * 60;

        if (session_status() === PHP_SESSION_ACTIVE) {
            // session.auto_start: PHP opened one before any of this ran, under
            // the host's name and path. Too late to set anything up, and the
            // same case as a PHP that refuses to be told - so it is carried on
            // with in the same way. Leaving here, which is what this did, left
            // the session without its token, and nobody could sign in.
            self::$frozen = true;
            self::open($lifetime);
            return;
        }

        try {
            // The first call that can throw for the reason above, and it throws
            // before it has changed anything - so a refusal here means none of
            // what follows would have taken either.
            session_set_cookie_params(self::cookieParams());
            // A session id the client made up is never adopted: PHP mints one of
            // its own instead, which closes fixation before sign-in as well as
            // after it.
            @ini_set('session.use_strict_mode', '1');
            self::keepFor($lifetime);
            session_name('courseforge');
        } catch (Error $e) {
            if (!self::uploadProgressOn()) {
                throw $e;
            }
            // Degraded rather than down. The session runs under the host's
            // name and save path; the cookie's own attributes are put back by
            // reissueCookie(), which needs nothing but setcookie(). What cannot
            // be had this way is strict mode - and a sign-in regenerates the id
            // regardless, which is the half of fixation that matters. Nothing
            // is logged: it would be one line per request, and Diagnostics
            // reports the cause as a failed check, with the fix, where an
            // administrator looks.
            self::$frozen = true;
        }
        session_start();
        self::open($lifetime);
    }

    /** What a running session needs before a request may use it. */
    private static function open(int $lifetime): void
    {
        self::reissueCookie();

        if (isset($_SESSION['user'], $_SESSION['last_seen']) && (time() - (int)$_SESSION['last_seen']) > $lifetime) {
            $_SESSION = [];
            self::regenerate();
        }
        $_SESSION['last_seen'] = time();

        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(18));
        }
    }

    /** Whether the session had to be started without CourseForge's own settings. */
    public static function degraded(): bool
    {
        return self::$frozen;
    }

    /**
     * Whether this PHP refuses runtime changes to session settings while
     * upload-progress tracking is on - see $frozen.
     *
     * Asked of PHP rather than read off its version: distributions backport
     * the November 2026 fix to branches whose version number says nothing
     * about it (an 8.1.34 from a packaged repository refuses, the 8.1.34 from
     * php.net does not). Rewriting one setting with the value it already has
     * is a change PHP checks like any other, and leaves nothing changed. With a
     * session already running PHP would refuse for that reason instead, so the
     * answer is then the one boot() got.
     */
    public static function refusesRuntimeSettings(): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return self::$frozen;
        }
        try {
            @ini_set('session.use_strict_mode', (string)ini_get('session.use_strict_mode'));
            return false;
        } catch (Error) {
            return true;
        }
    }

    /** Whether PHP's upload-progress tracking is switched on - see $frozen. */
    public static function uploadProgressOn(): bool
    {
        return filter_var(ini_get('session.upload_progress.enabled'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * A new session id, with the cookie that carries it put right.
     *
     * Every place that regenerates goes through here, because in the degraded
     * mode above PHP writes the new cookie with the host's attributes, and
     * that cookie is the one the browser keeps.
     */
    public static function regenerate(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        session_regenerate_id(true);
        self::reissueCookie();
    }

    /**
     * Keeps a session alive for as long as the setting promises.
     *
     * `security.session_lifetime_minutes` is an idle timeout of eight hours by
     * default, and it was never more than a promise: PHP's garbage collector
     * deletes a session file that has not been touched for
     * session.gc_maxlifetime seconds, 1440 out of the box, so a signed-in
     * administrator who went to lunch came back to a sign-in form after
     * twenty-four minutes. Raising that number for this request is half the
     * answer. The other half is where the files live: in a save path shared
     * with other sites, their collectors sweep with their own lifetimes; and
     * Debian and Ubuntu switch PHP's own collection off and run a cron job
     * that sweeps the system directory by php.ini's number, which no runtime
     * setting reaches. So the files move into a directory of CourseForge's
     * own under the data directory, swept by PHP itself and by nobody else.
     *
     * Only for the plain file handler: a host that keeps sessions in Redis or
     * Memcached has a save path that is an address, not a directory, and its
     * own idea of expiry. And only where the directory can be made and
     * written, with the same deny file as the data directory beside the
     * session files - otherwise the host's path stands, as before.
     */
    private static function keepFor(int $lifetime): void
    {
        if ($lifetime > (int)ini_get('session.gc_maxlifetime')) {
            @ini_set('session.gc_maxlifetime', (string)$lifetime);
        }

        $path = self::savePath();
        if ($path === '') {
            return;
        }
        session_save_path($path);
        // PHP's own collector is the only one that will ever look in here. A
        // probability of 0 is how Debian hands collection to its cron job.
        if ((int)ini_get('session.gc_probability') <= 0) {
            @ini_set('session.gc_probability', '1');
        }
    }

    /** The private session directory, ready for use, or '' to stay on the host's. */
    public static function savePath(): string
    {
        if (strtolower(trim((string)ini_get('session.save_handler'))) !== 'files') {
            return '';
        }
        $path = CF_DATA . '/sessions';
        try {
            if (!is_dir($path)) {
                DataDirectory::ensure();
                if (!@mkdir($path, 0770, true) && !is_dir($path)) {
                    return '';
                }
            }
            if (!is_writable($path)) {
                return '';
            }
            // Session files are named after the session id, which is the one
            // secret in them. The data directory's deny file already covers
            // this directory on a server that reads it; this one is for the
            // server that only looks one level deep. Only `sess_` files are
            // ever swept, so it stays.
            $guard = $path . '/.htaccess';
            if (!is_file($guard) && @file_put_contents($guard, DataDirectory::content(), LOCK_EX) === false) {
                return '';
            }
        } catch (Throwable) {
            return '';
        }
        return $path;
    }

    /** @return array{lifetime:int,path:string,httponly:bool,samesite:string,secure:bool} */
    private static function cookieParams(): array
    {
        // /app/api/index.php → /app/
        $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
        $dir = preg_replace('#/api$#', '', $dir) ?? $dir;

        // Behind a proxy that maps the top of a site to a folder of this
        // server, the browser never asks for the folder, and a cookie scoped to
        // it is never sent back: signing in led back to the sign-in form. Where
        // the public address says another folder than the request does, the
        // cookie is good for the whole host instead.
        $public = trim(Config::str('app.public_url', ''));
        if ($public !== '' && rtrim((string)parse_url($public, PHP_URL_PATH), '/') !== $dir) {
            $dir = '';
        }

        return [
            'lifetime' => 0,
            'path' => $dir === '' ? '/' : $dir . '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => self::isHttps(),
        ];
    }

    /**
     * Puts CourseForge's cookie attributes on the session cookie PHP just sent.
     *
     * Only in the degraded mode, where session_set_cookie_params() was refused
     * and PHP wrote the cookie with the host's defaults - which are, as often
     * as not, no HttpOnly, no SameSite and a path of "/". setcookie() is not a
     * session setting and is not refused, so PHP's header is swapped for one
     * with the right attributes, under the name and id PHP chose.
     */
    private static function reissueCookie(): void
    {
        if (!self::$frozen || headers_sent() || session_status() !== PHP_SESSION_ACTIVE || !ini_get('session.use_cookies')) {
            return;
        }
        $name = (string)session_name();
        $ours = false;
        $others = [];
        foreach (headers_list() as $line) {
            if (stripos($line, 'set-cookie:') !== 0) {
                continue;
            }
            if (str_starts_with(ltrim(substr($line, 11)), $name . '=')) {
                $ours = true;
            } else {
                $others[] = $line;
            }
        }
        if (!$ours) {
            return; // PHP sent nothing this time: the browser's cookie is still the one we wrote
        }
        header_remove('Set-Cookie');
        foreach ($others as $line) {
            header($line, false);
        }
        $params = self::cookieParams();
        setcookie($name, (string)session_id(), [
            'expires' => 0,
            'path' => $params['path'],
            'secure' => $params['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function isHttps(): bool
    {
        $https = (string)($_SERVER['HTTPS'] ?? '');
        if ($https !== '' && strtolower($https) !== 'off') {
            return true;
        }
        return strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    public static function csrf(): string
    {
        return (string)($_SESSION['csrf'] ?? '');
    }

    public static function csrfValid(string $token): bool
    {
        $expected = self::csrf();
        return $expected !== '' && hash_equals($expected, $token);
    }

    /**
     * Writes the session and releases its exclusive file lock.
     *
     * PHP holds that lock for the whole request, which serialises every
     * concurrent request of the same user. The long-running endpoints call this
     * so parallel page generation is genuinely parallel. $_SESSION stays
     * readable afterwards – it just must not be written any more.
     */
    public static function release(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['last_seen'] = time();
            session_write_close();
        }
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            // The path the cookie was really written with: in the degraded
            // mode that is ours, not the one PHP believes it set.
            setcookie(session_name() ?: 'courseforge', '', [
                'expires' => time() - 42000,
                'path' => self::$frozen ? self::cookieParams()['path'] : $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
    }
}
