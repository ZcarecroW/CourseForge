<?php
declare(strict_types=1);

namespace CourseForge\Api;

use CourseForge\Ai\ChapterPlanner;
use CourseForge\Ai\PageReviewer;
use CourseForge\Ai\Researcher;
use CourseForge\Domain\ChapterPlans;
use CourseForge\Domain\Chapters;
use CourseForge\Domain\Overlaps;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Research;
use CourseForge\Domain\UsageLog;
use CourseForge\Security\Access;
use CourseForge\Security\Actor;
use CourseForge\Support\HttpException;
use CourseForge\Support\Request;
use CourseForge\Support\Runtime;

/**
 * What surrounds the writing of a course: the briefing and the chapter plans
 * it is written from, the search for repeated passages and the check
 * afterwards, and what all of it used.
 *
 * Each of these has a tool over MCP that does the same; see ChapterTools.
 */
final class WritingController
{
    /** @return array<string,mixed> */
    public static function plans(Request $request, ?Actor $actor): array
    {
        return ['chapters' => ChapterPlans::overview(self::course($request, $actor))];
    }

    /** @return array<string,mixed> */
    public static function plan(Request $request, ?Actor $actor): array
    {
        $project = self::course($request, $actor);
        return ['plan' => ChapterPlans::of(Chapters::require((int)$project['id'], $request->id('chapterId')))];
    }

    /** Stores a plan somebody edited, or clears it. @return array<string,mixed> */
    public static function savePlan(Request $request, ?Actor $actor): array
    {
        $project = self::course($request, $actor);
        $chapterId = $request->id('chapterId');
        $result = ChapterPlans::store((int)$project['id'], $chapterId, $request->raw('plan'), Research::SOURCE_MANUAL);
        return $result + [
            'plan' => ChapterPlans::of(Chapters::require((int)$project['id'], $chapterId)),
            'chapters' => ChapterPlans::overview($project),
        ];
    }

    /** Has the outline model plan a chapter. @return array<string,mixed> */
    public static function generatePlan(Request $request, ?Actor $actor): array
    {
        $project = self::course($request, $actor);
        $profile = self::profile($project);
        Runtime::beginLongRequest();
        $chapter = ChapterPlanner::run($profile, $project, $request->id('chapterId'), $request->raw('feedback'));
        return ['plan' => ChapterPlans::of($chapter), 'chapters' => ChapterPlans::overview($project)];
    }

    /** Has the outline model research the course. @return array<string,mixed> */
    public static function generateResearch(Request $request, ?Actor $actor): array
    {
        $project = self::course($request, $actor);
        $profile = self::profile($project);
        Runtime::beginLongRequest();
        Researcher::run($profile, $project);
        return ['project' => Projects::tree((string)$project['username'], (int)$project['id'])];
    }

    /** @return array<string,mixed> */
    public static function overlaps(Request $request, ?Actor $actor): array
    {
        $project = self::course($request, $actor);
        // Reading the whole course takes a moment on a large one, and nothing
        // in it needs the session.
        Runtime::beginLongRequest();
        return ['overlaps' => Overlaps::find((int)$project['id'])];
    }

    /** Has the page model check one page. @return array<string,mixed> */
    public static function review(Request $request, ?Actor $actor): array
    {
        $project = self::course($request, $actor);
        $pageId = $request->id('pageId');
        $profile = self::profile($project);
        Runtime::beginLongRequest();
        $result = PageReviewer::run($profile, $project, $pageId, true, true);
        return ['page' => Pages::detail((int)$project['id'], $pageId), 'result' => $result];
    }

    /** @return array<string,mixed> */
    public static function usage(Request $request, ?Actor $actor): array
    {
        return ['usage' => UsageLog::summary((int)self::course($request, $actor)['id'])];
    }

    /** @return array<string,mixed> */
    private static function course(Request $request, ?Actor $actor): array
    {
        return Access::project($actor ?? throw HttpException::unauthorized(), $request->id('id'));
    }

    /**
     * The course's own profile, which is its owner's - whoever is asking.
     *
     * @param array<string,mixed> $project
     * @return array<string,mixed>
     */
    private static function profile(array $project): array
    {
        if ($project['profile_id'] === null) {
            throw HttpException::unprocessable('Assign a profile to this course first.');
        }
        return Profiles::data((string)$project['username'], (int)$project['profile_id']);
    }
}
