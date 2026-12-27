<?php
declare(strict_types=1);

namespace CourseForge\Ai;

/**
 * What a request used, in one shape whoever answered it.
 *
 * Every provider counts tokens and every one writes them down differently: one
 * reports what it read from the cache beside the input and another inside it,
 * one calls thinking part of the output and another adds it on top. Read here
 * once, so that everything above can compare a page written by Claude with one
 * written by Gemini:
 *
 *   input        prompt tokens paid in full - never including the two below
 *   cache_read   prompt tokens served from the provider's cache
 *   cache_write  prompt tokens written to it, where that is billed apart
 *   output       everything the model produced, its thinking included
 *   reasoning    how much of the output was thinking, where the provider says
 *   searches     web searches the provider ran for the request
 *
 * One page can take more than one request - a search that was paused and
 * resumed, an answer fetched in several pieces, a retry without a field the
 * model refused - and every one of them is billed. So the counting is opened
 * before the provider is asked and closed after it answers, and the one method
 * all requests go through adds each response in between.
 */
final class Usage
{
    public const NONE = [
        'input' => 0, 'cache_read' => 0, 'cache_write' => 0, 'output' => 0, 'reasoning' => 0, 'searches' => 0,
    ];

    /** @var array<string,int>|null null while nobody is counting */
    private static ?array $open = null;

    public static function begin(): void
    {
        self::$open = self::NONE;
    }

    /** Adds one response body. Costs nothing when nobody is counting. */
    public static function note(mixed $body): void
    {
        if (self::$open !== null && is_array($body)) {
            self::$open = self::add(self::$open, self::read($body));
        }
    }

    /** @return array<string,int> */
    public static function end(): array
    {
        $total = self::$open ?? self::NONE;
        self::$open = null;
        return $total;
    }

    /**
     * @param array<string,int> $a
     * @param array<string,int> $b
     * @return array<string,int>
     */
    public static function add(array $a, array $b): array
    {
        foreach (self::NONE as $key => $_) {
            $a[$key] = ($a[$key] ?? 0) + ($b[$key] ?? 0);
        }
        return $a;
    }

    /** @param array<string,int> $usage */
    public static function isEmpty(array $usage): bool
    {
        return array_sum($usage) === 0;
    }

    /**
     * The counts out of one response body, or out of the bare `usage` object a
     * batch result carries.
     *
     * @param array<string,mixed> $body
     * @return array<string,int>
     */
    public static function read(array $body): array
    {
        $gemini = $body['usageMetadata'] ?? (isset($body['promptTokenCount']) ? $body : null);
        if (is_array($gemini)) {
            $cached = self::int($gemini, 'cachedContentTokenCount');
            $thoughts = self::int($gemini, 'thoughtsTokenCount');
            return [
                'input' => max(0, self::int($gemini, 'promptTokenCount') - $cached) + self::int($gemini, 'toolUsePromptTokenCount'),
                'cache_read' => $cached,
                'cache_write' => 0,
                'output' => self::int($gemini, 'candidatesTokenCount') + $thoughts,
                'reasoning' => $thoughts,
                'searches' => count((array)($body['candidates'][0]['groundingMetadata']['webSearchQueries'] ?? [])),
            ];
        }

        $usage = is_array($body['usage'] ?? null) ? $body['usage'] : $body;

        // Chat Completions and everything that speaks it.
        if (isset($usage['prompt_tokens'])) {
            $details = (array)($usage['prompt_tokens_details'] ?? []);
            $read = self::int($details, 'cached_tokens');
            $write = self::int($details, 'cache_write_tokens');
            return [
                'input' => max(0, self::int($usage, 'prompt_tokens') - $read - $write),
                'cache_read' => $read,
                'cache_write' => $write,
                'output' => self::int($usage, 'completion_tokens'),
                'reasoning' => self::int((array)($usage['completion_tokens_details'] ?? []), 'reasoning_tokens'),
                // OpenRouter's own name for it, and the one it passes on.
                'searches' => self::int((array)($usage['server_tool_use_details'] ?? $usage['server_tool_use'] ?? []), 'web_search_requests'),
            ];
        }

        // OpenAI's Responses API: the same field names as Anthropic, but with
        // the cached part inside the input rather than beside it.
        if (isset($usage['input_tokens_details'])) {
            $details = (array)$usage['input_tokens_details'];
            $read = self::int($details, 'cached_tokens');
            $write = self::int($details, 'cache_write_tokens');
            $searches = array_filter(
                (array)($body['output'] ?? []),
                static fn(mixed $item): bool => is_array($item) && ($item['type'] ?? '') === 'web_search_call'
            );
            return [
                'input' => max(0, self::int($usage, 'input_tokens') - $read - $write),
                'cache_read' => $read,
                'cache_write' => $write,
                'output' => self::int($usage, 'output_tokens'),
                'reasoning' => self::int((array)($usage['output_tokens_details'] ?? []), 'reasoning_tokens'),
                'searches' => count($searches),
            ];
        }

        return [
            'input' => self::int($usage, 'input_tokens'),
            'cache_read' => self::int($usage, 'cache_read_input_tokens'),
            'cache_write' => self::int($usage, 'cache_creation_input_tokens'),
            'output' => self::int($usage, 'output_tokens'),
            'reasoning' => self::int((array)($usage['output_tokens_details'] ?? []), 'thinking_tokens'),
            'searches' => self::int((array)($usage['server_tool_use'] ?? []), 'web_search_requests'),
        ];
    }

    /** @param array<string,mixed> $from */
    private static function int(array $from, string $key): int
    {
        $value = $from[$key] ?? 0;
        // A float beyond what an int holds is no count of anything.
        return is_int($value) ? max(0, $value) : (is_float($value) && $value > 0 && $value < 1e15 ? (int)$value : 0);
    }
}
