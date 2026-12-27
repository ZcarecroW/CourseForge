<?php
declare(strict_types=1);

namespace CourseForge\Mcp;

use CourseForge\Mcp\Handlers\AccountTools;
use CourseForge\Mcp\Handlers\AdminTools;
use CourseForge\Mcp\Handlers\BookStackDevTools;
use CourseForge\Mcp\Handlers\ChapterTools;
use CourseForge\Mcp\Handlers\CourseTools;
use CourseForge\Mcp\Handlers\DetailTools;
use CourseForge\Mcp\Handlers\GuideTools;
use CourseForge\Mcp\Handlers\PageTools;
use CourseForge\Mcp\Handlers\ProfileTools;
use CourseForge\Mcp\Handlers\PublishTools;
use CourseForge\Mcp\Handlers\ResearchTools;
use CourseForge\Mcp\Handlers\RunTools;
use CourseForge\Mcp\Handlers\StructureTools;
use CourseForge\Mcp\Handlers\TagTools;
use CourseForge\Security\Actor;
use CourseForge\Support\HttpException;

/**
 * What CourseForge offers an MCP client.
 *
 * CourseForge 3 offered six tools, all of them variations on "hand Claude a
 * writing brief and take the page back". That inversion is still here and is
 * still the cheapest way to write a course - the work happens inside the Claude
 * application, on somebody's own subscription, and the server never holds a
 * credential.
 *
 * What 4.0 adds is the other half: everything the browser can do. Create a
 * course, have CourseForge design the outline with the profile's own model,
 * start a five-hundred-page batch run that carries on for a day after the
 * client has disconnected, watch it, publish the result, and - for an
 * administrator - manage accounts, settings and updates. A person talking to
 * Claude Code should not have to open the web interface to do something the web
 * interface can do.
 *
 * Three rules hold the surface together:
 *
 *   - **the connection never exceeds the account.** Every tool runs as the
 *     Actor the token resolves to, through the same Access checks the HTTP API
 *     uses. An administrator's token can reach everything; a normal account's
 *     token reaches that account's own courses and nothing else.
 *   - **scopes narrow, never widen.** A connection may be limited to some tool
 *     groups. The `admin` group is unavailable to a normal account whatever the
 *     token asks for.
 *   - **a tool that spends money says so**, in its description and in its
 *     annotations, because "generate the whole course" and "show me the course"
 *     cost very different amounts.
 */
final class Tools
{
    /** @var array<string,Tool>|null */
    private static ?array $index = null;

    /**
     * Every tool, keyed by name.
     *
     * @return array<string,Tool>
     */
    public static function registry(): array
    {
        if (self::$index !== null) {
            return self::$index;
        }

        $tools = [
            ...AccountTools::tools(),
            ...GuideTools::tools(),
            ...CourseTools::tools(),
            ...ResearchTools::tools(),
            ...StructureTools::tools(),
            ...ChapterTools::tools(),
            ...PageTools::tools(),
            ...DetailTools::tools(),
            ...TagTools::tools(),
            ...RunTools::tools(),
            ...ProfileTools::tools(),
            ...BookStackDevTools::tools(),
            ...PublishTools::tools(),
            ...AdminTools::tools(),
        ];

        $index = [];
        foreach ($tools as $tool) {
            $index[$tool->name] = $tool;
        }
        return self::$index = $index;
    }

    /**
     * The catalogue this connection may see, in the shape `tools/list` returns.
     *
     * @param string[] $scopes what the connection asked for; empty for everything allowed
     * @return array<int,array<string,mixed>>
     */
    public static function catalogue(Actor $actor, array $scopes = []): array
    {
        $allowed = Scopes::effective($actor, $scopes);

        $out = [];
        foreach (self::registry() as $tool) {
            if (!self::visible($tool, $actor, $allowed)) {
                continue;
            }
            $out[] = $tool->describe();
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> the scope catalogue, for the Connect screen */
    public static function scopes(): array
    {
        $counts = [];
        foreach (self::registry() as $tool) {
            $counts[$tool->scope] = ($counts[$tool->scope] ?? 0) + 1;
        }

        return array_map(static function (array $group) use ($counts): array {
            $group['tools'] = $counts[$group['key']] ?? 0;
            return $group;
        }, Scopes::catalogue());
    }

    /**
     * Runs one tool.
     *
     * A tool the connection cannot see is reported as unknown rather than as
     * forbidden. The model does not need to learn that a tool exists which it
     * may not call - it needs to stop trying, and an unknown-tool answer does
     * that without teaching it anything.
     *
     * @param array<string,mixed> $arguments
     * @param string[] $scopes
     * @return array{text:string,data:array<string,mixed>|null}
     */
    public static function call(Actor $actor, string $name, array $arguments, array $scopes = []): array
    {
        $tool = self::registry()[$name] ?? null;
        $allowed = Scopes::effective($actor, $scopes);

        if ($tool === null || !self::visible($tool, $actor, $allowed)) {
            throw HttpException::notFound(self::unknown($name));
        }

        // For the duration of this call, a tool may ask what the connection
        // running it is allowed to do. Restored in the finally so a tool that
        // throws does not leave its scopes behind for the next one.
        $previous = Scopes::using($allowed);
        try {
            $result = $tool->run($actor, $arguments);
        } finally {
            Scopes::using($previous);
        }

        if (is_string($result)) {
            return ['text' => $result, 'data' => null];
        }
        if (!is_array($result)) {
            return ['text' => (string)json_encode($result), 'data' => null];
        }

        return ['text' => self::json($result), 'data' => $result];
    }

    /**
     * Whether a tool of this name exists on this connection.
     *
     * The server asks before a call is made, so that an unknown tool can be
     * answered as the protocol error the specification says it is rather than
     * as a tool that ran and failed. The answer comes from visible(), the same
     * place call() and catalogue() ask, so the three cannot disagree.
     *
     * @param string[] $scopes
     */
    public static function available(Actor $actor, string $name, array $scopes = []): bool
    {
        $tool = self::registry()[$name] ?? null;
        return $tool !== null && self::visible($tool, $actor, Scopes::effective($actor, $scopes));
    }

    /** What an unknown tool is called, in the one sentence every refusal uses. */
    public static function unknown(string $name): string
    {
        return 'There is no tool called "' . $name . '" on this connection. Call tools/list to see what there is.';
    }

    /**
     * Whether this connection may see and call one tool.
     *
     * Asked in exactly one place, so that listing a tool and running it can
     * never disagree - a tool that appears but refuses, or refuses but appears,
     * is worse than either.
     *
     * @param string[] $allowed
     */
    private static function visible(Tool $tool, Actor $actor, array $allowed): bool
    {
        if ($tool->admin && !$actor->isAdmin()) {
            return false;
        }
        // One tool is exempt from the narrowing: see the note in Scopes.
        return $tool->alwaysAvailable || in_array($tool->scope, $allowed, true);
    }

    /** @param array<string,mixed> $data */
    public static function json(array $data): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
        $json = (string)json_encode($data, $flags);
        // Indented it is easier to read, and half as long again: something only
        // a short answer can afford.
        return strlen($json) < 20000 ? (string)json_encode($data, $flags | JSON_PRETTY_PRINT) : $json;
    }

    /** Test seam, and what an update calls after replacing these files. */
    public static function flush(): void
    {
        self::$index = null;
    }
}
