<?php
declare(strict_types=1);

namespace CourseForge\Ai;

use CourseForge\Ai\Provider\Provider;
use CourseForge\Ai\Provider\Providers;
use CourseForge\Ai\Provider\SearchCapable;
use CourseForge\Domain\UsageLog;
use CourseForge\Support\Config;
use CourseForge\Support\HttpException;
use CourseForge\Support\Runtime;

/**
 * One chat completion for one profile slot ("overview" or "page").
 *
 * Keeping the slot lookup here means the generators only deal with prompts,
 * never with accounts, models, providers or temperatures.
 *
 * A slot whose model carries the `:batch` suffix still answers live through
 * this class. That is deliberate: batching one request would mean waiting up to
 * a day for a single page. The suffix is honoured where it pays – the bulk run
 * in BatchRunner – and ignored when a person is sitting in the editor waiting
 * for one page to come back.
 */
final class Completion
{
    /**
     * @param array<string,mixed> $profile
     * @param string[] $context the shared segments that go ahead of $system - see AiRequest
     * @param string[] $earlier the pages that go ahead of $user - see AiRequest
     * @param array{project_id?:int,chapter_id?:int|null,page_id?:int|null,kind?:string} $for
     *        what the request is for, which is what its usage is filed under
     */
    public static function run(
        array $profile,
        string $slot,
        string $system,
        string $user,
        bool $research = false,
        int $maxSearches = 0,
        array $context = [],
        array $earlier = [],
        string $effort = '',
        array $for = [],
    ): string {
        $request = self::request($profile, $slot, $system, $user, $research, $maxSearches, $context, $earlier, $effort);
        $provider = self::provider($profile, $slot);

        // Filed whether or not there is an answer to show for it: a page that
        // was declined or cut off has been paid for all the same.
        Usage::begin();
        try {
            return $provider->chat($request);
        } finally {
            UsageLog::record($for, $request->model, Usage::end());
            Runtime::stillWorking();
        }
    }

    /**
     * The request a slot would send, without sending it.
     *
     * @param array<string,mixed> $profile
     * @param string[] $context
     * @param string[] $earlier
     */
    public static function request(
        array $profile,
        string $slot,
        string $system,
        string $user,
        bool $research = false,
        int $maxSearches = 0,
        array $context = [],
        array $earlier = [],
        string $effort = '',
    ): AiRequest {
        $config = self::modelConfig($profile, $slot);
        return new AiRequest(
            ModelId::base($config['model']),
            $system,
            $user,
            $config['temperature'],
            $config['max_tokens'],
            $research,
            $maxSearches,
            $context,
            $earlier,
            $effort === 'default' ? '' : $effort,
        );
    }

    /** @param array<string,mixed> $profile */
    public static function provider(array $profile, string $slot): Provider
    {
        return Providers::fromProfile($profile, self::modelConfig($profile, $slot)['ai_id']);
    }

    /**
     * Whether the model of a slot has a web search to do its research with.
     *
     * Asked before a prompt says "look it up": a model without the tool does not
     * say so, it invents what it would have found.
     *
     * @param array<string,mixed> $profile
     */
    public static function searches(array $profile, string $slot, bool $queued = false): bool
    {
        try {
            $provider = self::provider($profile, $slot);
        } catch (HttpException) {
            return false;
        }
        return $provider instanceof SearchCapable && $provider->supportsSearch()
            && (!$queued || $provider->searchesInQueue());
    }

    /** True when this slot is configured to go through the provider's batch queue. */
    public static function isBatched(array $profile, string $slot): bool
    {
        return ModelId::isBatch(self::modelConfig($profile, $slot)['model']);
    }

    /**
     * @param array<string,mixed> $profile
     * @return array{ai_id:string,model:string,temperature:float,max_tokens:int}
     */
    public static function modelConfig(array $profile, string $slot): array
    {
        $config = (array)($profile['models'][$slot] ?? []);
        $aiId = (string)($config['ai_id'] ?? '');
        $model = trim((string)($config['model'] ?? ''));

        if ($aiId === '' || $model === '') {
            throw HttpException::unprocessable(
                'This profile has no AI account and model configured for "' . $slot . '". Open Profiles → Models to set one.'
            );
        }
        return [
            'ai_id' => $aiId,
            'model' => $model,
            'temperature' => (float)($config['temperature'] ?? 0.7),
            'max_tokens' => max(0, (int)($config['max_tokens'] ?? 0)),
        ];
    }

    /** @param array<string,mixed> $profile */
    public static function language(array $profile): string
    {
        $language = trim((string)($profile['language'] ?? ''));
        return $language !== '' ? $language : Config::str('app.default_language', 'English');
    }
}
