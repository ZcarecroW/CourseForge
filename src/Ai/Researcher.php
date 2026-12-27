<?php
declare(strict_types=1);

namespace CourseForge\Ai;

use CourseForge\Ai\Provider\SearchCapable;
use CourseForge\Domain\Details;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Research;
use CourseForge\Support\HttpException;

/**
 * The course briefing, made by CourseForge's own model.
 *
 * What a briefing is, and that a client or a person can write one just as
 * well, is in Research. This is the third way, for a course nobody is
 * connected to: the outline model searches the web once, and what it found is
 * stored where the outline, every chapter plan and every page read it.
 */
final class Researcher
{
    /**
     * Whether the profile's outline model has a web search to do it with.
     *
     * @param array<string,mixed> $profile
     */
    public static function canSearch(array $profile): bool
    {
        try {
            $provider = Completion::provider($profile, 'overview');
        } catch (HttpException) {
            return false;
        }
        return $provider instanceof SearchCapable && $provider->supportsSearch();
    }

    /**
     * Researches the course and stores the findings.
     *
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $project
     * @return array<string,mixed> the course, with its briefing
     */
    public static function run(array $profile, array $project): array
    {
        if (!self::canSearch($profile)) {
            throw HttpException::unprocessable(
                'The model that designs this course has no web search. Pick one from Anthropic, Google, OpenAI or '
                . 'OpenRouter in the profile, let a connected client research the course, or write the briefing by hand.'
            );
        }

        $searches = Research::searchBudget(Details::resolve(...Projects::chain($project))['params']);
        $findings = Completion::run(
            $profile,
            'overview',
            'You research subjects for course authors. You answer with your findings and nothing else, in '
                . Completion::language($profile) . ', keeping names, code and versions as they are.',
            Research::assignment($project, $searches),
            true,
            $searches,
            for: ['project_id' => (int)$project['id'], 'kind' => 'briefing'],
        );
        Research::store((string)$project['username'], (int)$project['id'], $findings, Research::SOURCE_MODEL);

        return Projects::require((string)$project['username'], (int)$project['id']);
    }

    /**
     * The course as it is, or with a briefing if it asks for one, has none,
     * and there is a model to write it.
     *
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $project
     * @return array<string,mixed>
     */
    public static function ensure(array $profile, array $project): array
    {
        $wanted = Details::resolve(...Projects::chain($project))['features']['course_research'] ?? false;
        return $wanted && !Research::has($project) && self::canSearch($profile)
            ? self::run($profile, $project)
            : $project;
    }
}
