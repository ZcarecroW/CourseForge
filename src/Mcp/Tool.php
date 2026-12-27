<?php
declare(strict_types=1);

namespace CourseForge\Mcp;

use Closure;
use CourseForge\Security\Actor;
use CourseForge\Support\HttpException;

/**
 * One tool, declared once.
 *
 * The definition and the implementation live in the same object because the
 * alternative - a catalogue in one place and a `match` in another - is a pair
 * that drifts. A tool that is renamed, given a new argument or restricted to
 * administrators changes in exactly one place here.
 *
 * The annotations are hints the protocol defines for clients that want to warn
 * a person before something happens. They are advisory, so nothing in
 * CourseForge relies on them for safety - the handler checks the role and the
 * ownership itself - but a client that greys out a destructive tool by default
 * is doing something useful with them, and they cost one line each.
 */
final class Tool
{
    /**
     * @param array<string,mixed> $properties JSON Schema properties for the arguments
     * @param string[] $required
     * @param Closure(Actor, array<string,mixed>):mixed $handler
     */
    public function __construct(
        public readonly string $name,
        public readonly string $scope,
        public readonly string $title,
        public readonly string $description,
        public readonly array $properties,
        public readonly array $required,
        public readonly Closure $handler,
        public readonly bool $readOnly = false,
        public readonly bool $destructive = false,
        public readonly bool $idempotent = false,
        public readonly bool $admin = false,
        public readonly bool $spends = false,
        public readonly ?bool $openWorld = null,
        public readonly int $maxResultChars = 0,
        public readonly bool $alwaysAvailable = false,
    ) {
    }

    /**
     * The tool as `tools/list` returns it.
     *
     * An input schema with no properties has to serialise as an object, not as
     * an empty array, or a strict client rejects the whole listing - which is
     * why the empty case is a stdClass rather than `[]`.
     *
     * @return array<string,mixed>
     */
    public function describe(): array
    {
        $description = $this->description;
        if ($this->spends) {
            $description .= ' This spends credit on the account\'s own AI provider.';
        }

        return [
            'name' => $this->name,
            'title' => $this->title,
            'description' => $description,
            'inputSchema' => [
                'type' => 'object',
                'properties' => $this->properties === [] ? new \stdClass() : $this->properties,
                'required' => $this->required,
                'additionalProperties' => false,
            ],
            // Every hint is stated explicitly because the protocol's defaults
            // are pessimistic: a tool that says nothing is assumed destructive
            // and open-world, and a client that warns on those would warn on
            // list_courses.
            'annotations' => [
                'title' => $this->title,
                'readOnlyHint' => $this->readOnly,
                'destructiveHint' => $this->destructive,
                'idempotentHint' => $this->idempotent,
                'openWorldHint' => $this->openWorld ?? $this->spends,
            ],
        ] + $this->meta();
    }

    /**
     * Client-specific hints, in the `_meta` slot the protocol reserves for them.
     *
     * Claude Code moves a tool result out of the conversation and into a file
     * once it passes 25,000 tokens (MAX_MCP_OUTPUT_TOKENS) or 50,000
     * characters, which a finished course would pass several times over. A
     * tool that can legitimately return a great deal says so here, and Claude
     * Code raises that tool's threshold to the declared figure, up to a hard
     * ceiling of 500,000 characters - which is why the value is capped at the
     * same number (code.claude.com/docs/en/mcp, checked 2026-11-30).
     *
     * @return array<string,mixed>
     */
    private function meta(): array
    {
        if ($this->maxResultChars <= 0) {
            return [];
        }
        return ['_meta' => ['anthropic/maxResultSizeChars' => min($this->maxResultChars, 500000)]];
    }

    /** @param array<string,mixed> $arguments */
    public function run(Actor $actor, array $arguments): mixed
    {
        $this->check($arguments, $this->properties, '');
        return ($this->handler)($actor, $arguments);
    }

    /** Names arguments used to have. Still read, never offered. */
    private const FORMER = ['instance_id' => ['bookstack_id', 'instance'], 'scope' => ['part']];

    /**
     * Refuses an argument this tool does not have, or cannot read.
     *
     * The schema says additionalProperties: false, and not every client holds a
     * model to it. Ignored, a misspelt name turns into the opposite of what was
     * asked for: start_run with "page_ids" wrote every page of the course, and
     * a connection made with "scope" and "ttl" got every permission there is,
     * for ever. Saying so costs one more call and nothing else.
     *
     * @param array<string,mixed> $given
     * @param array<string,mixed> $declared
     */
    private function check(array $given, array $declared, string $in): void
    {
        foreach ($given as $name => $value) {
            $schema = $declared[$name] ?? null;
            if ($schema === null) {
                if (array_intersect(self::FORMER[$name] ?? [], array_keys($declared)) !== []) {
                    continue;
                }
                $closest = self::closest((string)$name, array_keys($declared));
                throw HttpException::unprocessable(
                    $this->name . ' has no argument "' . $in . mb_substr((string)$name, 0, 60) . '"'
                    . ($closest !== '' ? ' - did you mean "' . $in . $closest . '"?' : '.') . ' Nothing was done. '
                    . ($declared === [] ? 'It takes none.' : 'It takes: ' . implode(', ', array_keys($declared)) . '.')
                );
            }
            if ($value === null) {
                continue;
            }
            $wrong = self::unreadable($value, $schema);
            if ($wrong !== '') {
                throw HttpException::unprocessable(
                    '"' . $in . $name . '" must be ' . $wrong . '. Nothing was done.'
                );
            }
            // A list of objects with fields of its own, or one such object.
            $fields = $schema['items']['properties'] ?? null;
            if (is_array($fields) && is_array($value)) {
                foreach ($value as $i => $entry) {
                    $this->check((array)$entry, $fields, $name . '[' . $i . '].');
                }
            }
        }
    }

    /**
     * What a value should have been, or '' when it can be read as that. A
     * number or a yes written as text is one: not every client keeps them apart.
     *
     * @param array<string,mixed> $schema
     */
    private static function unreadable(mixed $value, array $schema): string
    {
        if (isset($schema['anyOf'])) {
            $wanted = array_map(static fn(array $one): string => self::unreadable($value, $one), $schema['anyOf']);
            return in_array('', $wanted, true) ? '' : implode(' or ', $wanted);
        }
        [$fits, $wanted] = match ($schema['type'] ?? '') {
            'string' => [is_scalar($value), 'text'],
            'integer' => [$value === '' || Args::isWhole($value), 'a whole number'],
            'number' => [is_numeric($value), 'a number'],
            'boolean' => [is_scalar($value) && filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== null, 'true or false'],
            'array' => [is_array($value) && array_is_list($value), 'a list'],
            'object' => [is_array($value) && ($value === [] || !array_is_list($value)), 'an object'],
            default => [true, ''],
        };
        return $fits ? '' : $wanted;
    }

    /**
     * The declared name somebody most likely meant, if one is close.
     *
     * @param array<int,int|string> $names
     */
    private static function closest(string $given, array $names): string
    {
        $best = '';
        $most = 55.0;
        foreach ($names as $name) {
            similar_text(strtolower($given), (string)$name, $alike);
            if (str_contains($given, (string)$name) || str_contains((string)$name, $given)) {
                $alike += 30;
            }
            if ($alike > $most) {
                $most = $alike;
                $best = (string)$name;
            }
        }
        return $best;
    }
}
