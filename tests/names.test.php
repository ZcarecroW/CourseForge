<?php
declare(strict_types=1);

/*
 * Every class a file names has to exist under the name it is used by.
 *
 * PHP looks a class up when the line is reached, so a missing `use` is a fatal
 * error in the one tool, on the one path, that nobody had run since. There is no
 * build step to notice it, so this reads every file the way the engine would.
 */

/** @return string[] "file:line Name" for every name nothing stands behind */
function namesNobodyKnows(string $file): array
{
    $tokens = array_values(array_filter(
        \PhpToken::tokenize((string)file_get_contents($file)),
        static fn(\PhpToken $token): bool => !$token->isIgnorable()
    ));

    $namespace = '';
    $imports = [];
    $depth = 0;
    $missing = [];
    foreach ($tokens as $i => $token) {
        $depth += ['{' => 1, '}' => -1][$token->text] ?? 0;
        $next = $tokens[$i + 1] ?? null;
        $previous = $tokens[$i - 1] ?? null;

        if ($token->is(T_NAMESPACE) && $next !== null && $next->is([T_NAME_QUALIFIED, T_STRING])) {
            $namespace = $next->text;
        }
        if ($token->is(T_USE) && $depth === 0 && $next !== null && $next->is([T_NAME_QUALIFIED, T_STRING])) {
            $as = $tokens[$i + 2]->is(T_AS) ? $tokens[$i + 3]->text : null;
            $parts = explode('\\', $next->text);
            $imports[$as ?? (string)end($parts)] = $next->text;
        }

        if (!$token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])
            || in_array(strtolower($token->text), ['self', 'static', 'parent', 'true', 'false', 'null'], true)) {
            continue;
        }
        $named = ($next !== null && $next->is(T_DOUBLE_COLON))
            || ($previous !== null && $previous->is([T_NEW, T_INSTANCEOF, T_EXTENDS, T_IMPLEMENTS]))
            || ($previous !== null && $previous->text === '(' && ($tokens[$i - 2] ?? null)?->is(T_CATCH));
        if (!$named || ($previous !== null && $previous->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]))) {
            continue;
        }

        if ($token->is(T_NAME_FULLY_QUALIFIED)) {
            $class = ltrim($token->text, '\\');
        } else {
            [$first, $rest] = explode('\\', $token->text, 2) + [1 => ''];
            $class = isset($imports[$first])
                ? $imports[$first] . ($rest !== '' ? '\\' . $rest : '')
                : ltrim($namespace . '\\' . $token->text, '\\');
        }
        // Of an extension not every host has; asked for before it is used.
        if ($class === 'Normalizer') {
            continue;
        }
        if (!class_exists($class) && !interface_exists($class) && !trait_exists($class) && !enum_exists($class)) {
            $missing[] = basename($file) . ':' . $token->line . ' ' . $token->text;
        }
    }
    return $missing;
}

test('every class a file names exists', static function (): void {
    $root = dirname(__DIR__);
    $files = [];
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
    ok(count($files) > 80, 'the whole of src is read');

    $missing = array_merge(...array_map(namesNobodyKnows(...), $files));
    same([], $missing, 'a name without a class behind it');
});

test('a missing import is noticed', static function (): void {
    $file = tempnam(sys_get_temp_dir(), 'cf-names');
    file_put_contents($file, "<?php\nnamespace CourseForge\\Mcp;\nuse CourseForge\\Support\\Db;\nDb::rows('x');\nLiveDriver::work(1.0);\n");
    try {
        same([basename($file) . ':5 LiveDriver'], namesNobodyKnows($file), 'the one that is not imported');
    } finally {
        unlink($file);
    }
});
