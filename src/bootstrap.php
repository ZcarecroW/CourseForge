<?php
/**
 * CourseForge 4 – bootstrap.
 *
 * Defines the two paths the whole application is anchored on and registers a
 * PSR-4 style autoloader for the `CourseForge\` namespace. No Composer, no
 * generated files: every class lives at src/<Namespace>/<Class>.php.
 */
declare(strict_types=1);

require_once __DIR__ . '/host.php';

const CF_VERSION = '5.6.0';

/** Absolute path of the installation root (the folder holding index.html). */
define('CF_ROOT', dirname(__DIR__));

/**
 * Writable directory holding everything that belongs to this installation
 * rather than to the release: app.sqlite, the settings it has overridden and
 * the update backups. Set COURSEFORGE_DATA_DIR to move it outside the document
 * root, which is the safest arrangement on any server.
 */
define('CF_DATA', rtrim((string)(getenv('COURSEFORGE_DATA_DIR') ?: CF_ROOT . '/data'), "/\\"));

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'CourseForge\\')) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen('CourseForge\\')));
    $file = __DIR__ . '/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

// Said in words, before the first call that needs one of them: without it the
// answer is a blank 500 and nothing in a browser says why. The functions are
// asked for rather than the extensions, because a host can take either away.
$missing = array_keys(array_filter([
    'mbstring' => !function_exists('mb_strlen') || !function_exists('mb_internal_encoding'),
    'ctype' => !function_exists('ctype_digit'),
    'session' => !function_exists('session_start') && PHP_SAPI !== 'cli',
    'pdo_sqlite' => !class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true),
    'curl' => !function_exists('curl_init'),
]));
if ($missing !== []) {
    $sentence = 'CourseForge cannot start: this PHP (' . PHP_VERSION . ') is missing ' . implode(', ', $missing)
        . '. Switch the extension' . (count($missing) > 1 ? 's' : '') . ' on in the hosting control panel or in php.ini.';
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $sentence . "\n");
        exit(1);
    }
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    exit(json_encode(['ok' => false, 'error' => $sentence]));
}
unset($missing);

mb_internal_encoding('UTF-8');
date_default_timezone_set('UTC');
