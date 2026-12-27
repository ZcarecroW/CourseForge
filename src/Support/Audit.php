<?php
declare(strict_types=1);

namespace CourseForge\Support;

/**
 * What was done to the installation, rather than to a course.
 *
 * One line per administrative act: an account created, a role changed, a
 * setting saved, an update installed, a connection revoked. It exists because
 * an installation with several accounts has to be able to answer "who did
 * that?" long after the fact, and because an unattended update at five in the
 * morning should leave a trace somewhere a person will actually look.
 *
 * Nothing secret is ever written here. A setting change records the key, never
 * the value.
 */
final class Audit
{
    /** How many entries are kept. Old ones are trimmed on write. */
    private const KEEP = 5000;

    /**
     * The entries anybody on the internet can cause, kept and trimmed apart
     * from the rest.
     *
     * A failed sign-in needs no account, so it is the one line a stranger can
     * write as often as they like. With a single cap for everything, a few
     * thousand wrong passwords pushed every account deletion and settings
     * change out of the log - the record of who did what, erased by the
     * people it would have been about. Trimmed as a class of their own, the
     * sign-in lines can only ever crowd out each other.
     */
    public const LOGIN_PREFIX = 'session.login';

    public static function record(string $actor, string $action, string $subject = '', string $detail = '', string $source = 'web'): void
    {
        try {
            Db::run(
                'INSERT INTO audit_log (ts, actor, action, subject, detail, ip, source) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [time(), mb_substr($actor, 0, 200), $action, mb_substr($subject, 0, 500), mb_substr($detail, 0, 2000), self::ip(), $source]
            );
            if (random_int(1, 50) === 1) {
                self::trim(str_starts_with($action, self::LOGIN_PREFIX));
            }
        } catch (\Throwable $e) {
            // An audit line is never worth failing the request it describes.
            Runtime::log('audit', $e);
        }
    }

    /** @return array<int,array<string,mixed>> */
    public static function recent(int $limit = 200, string $action = ''): array
    {
        $limit = max(1, min(1000, $limit));
        if ($action !== '') {
            // The filter is a prefix, so the two LIKE wildcards in it are
            // characters to match rather than patterns.
            $pattern = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $action) . '%';
            return Db::rows(
                "SELECT * FROM audit_log WHERE action LIKE ? ESCAPE '\\' ORDER BY id DESC LIMIT " . $limit,
                [$pattern]
            );
        }
        return Db::rows('SELECT * FROM audit_log ORDER BY id DESC LIMIT ' . $limit);
    }

    /**
     * Drops the oldest entries of one class beyond KEEP: the sign-in lines, or
     * everything else.
     *
     * The cut-off is the id of the KEEP-th newest row of that class rather than
     * MAX(id) minus KEEP, because ids are shared between the classes and a
     * flood of one would otherwise count against the other. Fewer than KEEP
     * rows means the subquery finds nothing, and `id < NULL` deletes nothing.
     * The limit is inlined - a class constant, not input - because SQLite will
     * not take a bound parameter in OFFSET as a number.
     */
    public static function trim(bool $logins): void
    {
        $class = $logins ? "action LIKE '" . self::LOGIN_PREFIX . "%'" : "action NOT LIKE '" . self::LOGIN_PREFIX . "%'";
        Db::run(
            'DELETE FROM audit_log WHERE ' . $class . ' AND id < (SELECT id FROM audit_log WHERE ' . $class
            . ' ORDER BY id DESC LIMIT 1 OFFSET ' . (self::KEEP - 1) . ')'
        );
    }

    private static function ip(): string
    {
        return (string)($_SERVER['REMOTE_ADDR'] ?? '');
    }
}
