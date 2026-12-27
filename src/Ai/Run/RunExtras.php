<?php
declare(strict_types=1);

namespace CourseForge\Ai\Run;

use CourseForge\Ai\Completion;
use CourseForge\Ai\Researcher;
use CourseForge\Domain\ChapterPlans;
use CourseForge\Domain\Chapters;
use CourseForge\Domain\Details;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Research;
use CourseForge\Support\Text;

/**
 * What a run does besides writing its pages, for the estimate before it.
 *
 * A quality level adds requests: chapters are planned, pages are given the
 * ones before them, finished pages are checked. An estimate that counts the
 * pages and keeps quiet about the rest is wrong exactly for the people who
 * chose to spend more. Counted once here, so that the browser and a connected
 * client are told the same.
 */
final class RunExtras
{
    private const TOKENS_PER_WORD = 1.5;

    /**
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $project
     * @param int[] $pageIds
     * @return array{plans:int,searches:int,earlier_tokens:int,checks:int,lines:string[]}
     */
    public static function of(array $profile, array $project, array $pageIds, bool $live): array
    {
        $projectId = (int)$project['id'];
        $unplanned = RunManager::unplannedChapters($project, $pageIds);
        $plansSearch = Researcher::canSearch($profile);
        $pagesSearch = Completion::searches($profile, 'page', !$live);

        $searches = 0;
        $openEnded = false;
        foreach ($unplanned as $chapterId) {
            $settings = ChapterPlans::settings($project, Chapters::require($projectId, $chapterId));
            if ($settings['research'] && $plansSearch) {
                $searches += $settings['searches'];
                $openEnded = $openEnded || $settings['searches'] === 0;
            }
        }

        $chain = Projects::chain($project);
        $planned = [];
        $before = [];
        $earlier = 0.0;
        $checks = 0;
        $searchingPages = 0;
        $unresearched = 0;
        foreach (Pages::outline($projectId) as $row) {
            $chapterId = (int)$row['chapter_id'];
            $details = Details::resolve(...$chain, ...[
                Details::decode((string)$row['chapter_settings']),
                Pages::settings($row),
            ]);
            $selected = in_array((int)$row['id'], $pageIds, true);
            $min = max(0, (int)($details['params']['min_length'] ?? 0));
            $max = max(0, (int)($details['params']['max_length'] ?? 0));

            if ($selected) {
                if ($live && ($details['features']['previous_pages'] ?? false)) {
                    $earlier += ($before[$chapterId] ?? 0) * self::TOKENS_PER_WORD;
                }
                $wantsSearch = (bool)($details['features']['web_research'] ?? false);
                $unresearched += $wantsSearch && !$pagesSearch ? 1 : 0;
                if ($wantsSearch && $pagesSearch) {
                    $searchingPages++;
                    $perPage = (int)($details['params']['research_max_searches'] ?? 0);
                    $searches += $perPage;
                    $openEnded = $openEnded || $perPage === 0;
                }
                $planned[$chapterId] ??= in_array($chapterId, $unplanned, true)
                    || ChapterPlans::has(Chapters::require($projectId, $chapterId));
                if (($details['features']['fact_check'] ?? false) && (Research::has($project) || $planned[$chapterId])) {
                    $checks++;
                }
            }
            if ($selected || $row['written'] === true) {
                $before[$chapterId] = ($before[$chapterId] ?? 0) + ($min > 0 && $max > 0 ? ($min + $max) / 2 : max($min, $max));
            }
        }

        $earlier = (int)round($earlier);
        $lines = [];
        if ($unplanned !== []) {
            $lines[] = (count($unplanned) === 1
                    ? '1 chapter has no plan yet and is planned first: one more request, on the outline model, before its pages are written.'
                    : Text::count(count($unplanned), 'chapter') . ' have no plan yet and are planned first: one more request each, on the '
                        . 'outline model, before their pages are written.');
        }
        if ($searches > 0 || $openEnded) {
            $lines[] = ($searches > 0 ? 'Up to ' . number_format($searches) . ' web searches' : 'An open number of web searches')
                . ($searchingPages > 0 ? ', most of them because ' . Text::count($searchingPages, 'page searches by itself', 'pages search by themselves') : ' for the chapter plans')
                . '. Providers bill a search apart from tokens, and what it finds is read as input.';
        }
        if ($unresearched > 0) {
            $lines[] = Text::count($unresearched, 'page is', 'pages are') . ' set to search the web, and ' . ($live
                    ? 'the model that writes the pages has no web search'
                    : 'this batch queue has no web search')
                . ', so the course facts, the chapter plans and what the model knows have to do.';
        }
        if ($earlier > 0) {
            $lines[] = 'Pages read the ones before them in their chapter: about ' . number_format($earlier)
                . ' more input tokens in all, most of them from the provider\'s cache at a fraction of the price.';
        }
        if ($checks > 0) {
            $lines[] = Text::count($checks, 'page is', 'pages are') . ' checked against the facts after writing: one more request'
                . ($checks === 1 ? '' : ' each') . ', which reads the page and answers with the corrections only.';
        }

        return [
            'plans' => count($unplanned),
            'searches' => $searches,
            'earlier_tokens' => $earlier,
            'checks' => $checks,
            'lines' => $lines,
        ];
    }
}
