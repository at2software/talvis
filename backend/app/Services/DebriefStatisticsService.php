<?php

namespace App\Services;

use App\Models\Company;
use App\Models\DebriefAction;
use App\Models\DebriefProblemCategory;
use App\Models\DebriefProjectDebrief;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DebriefStatisticsService {
    private const SEVERITY_WEIGHTS           = ['low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];
    private const MIN_CORRELATION_PROJECTS   = 2;
    private const SOLID_CORRELATION_PROJECTS = 3;

    public function getInsights(array $filters = []): array {
        $debriefs = $this->debriefsInPeriod($filters)
            ->with(['project.company', 'problems.category', 'positives.category'])
            ->get();

        $projects = $debriefs->groupBy('project_id')->map(fn (Collection $group) => $this->projectRow($group))->values();

        return [
            'summary'      => $this->summary($projects, $debriefs),
            'projects'     => $projects->sortByDesc(fn ($p) => $p['facts']['overrun_ratio'] ?? -INF)->values()->map(fn ($p) => $this->presentProjectRow($p))->all(),
            'topics'       => $this->topics($projects),
            'correlations' => $this->correlations($projects),
            'customers'    => $this->customers($projects),
            'actions'      => DebriefAction::open()->with(['problem', 'assignedUser', 'debrief.project'])->orderByRaw('due_at IS NULL')->orderBy('due_at')->get(),
        ];
    }
    public function getLessonsFor(Project $project): array {
        $relatedIds = Project::where('id', '!=', $project->id)
            ->where(function ($q) use ($project) {
                $q->where('company_id', $project->company_id);
                if ($project->product_id) {
                    $q->orWhere('product_id', $project->product_id);
                }
            })
            ->whereHas('debriefs')
            ->pluck('id');

        $actions = DebriefAction::forProjects($relatedIds)
            ->where(fn ($q) => $q->open()->orWhere('effect', 'helped'))
            ->with(['problem', 'assignedUser', 'debrief.project'])
            ->latest()
            ->limit(10)
            ->get();

        $problems = DB::table('debrief_problem_project_debrief as pivot')
            ->join('debrief_problems', 'pivot.debrief_problem_id', '=', 'debrief_problems.id')
            ->join('debrief_project_debriefs', 'pivot.debrief_project_debrief_id', '=', 'debrief_project_debriefs.id')
            ->whereIn('debrief_project_debriefs.project_id', $relatedIds)
            ->whereNull('debrief_problems.deleted_at')
            ->whereNull('debrief_project_debriefs.deleted_at')
            ->leftJoin('debrief_problem_categories', 'debrief_problems.debrief_problem_category_id', '=', 'debrief_problem_categories.id')
            ->groupBy('debrief_problems.id', 'debrief_problems.title', 'debrief_problems.side', 'debrief_problem_categories.name')
            ->select(
                'debrief_problems.id',
                'debrief_problems.title',
                'debrief_problems.side',
                'debrief_problem_categories.name as topic',
                DB::raw('COUNT(DISTINCT debrief_project_debriefs.project_id) as projects_count'),
                DB::raw('SUM(COALESCE(pivot.impact_hours, 0)) as impact_hours')
            )
            ->orderByDesc('projects_count')
            ->orderByDesc('impact_hours')
            ->limit(5)
            ->get();

        return [
            'related_projects' => $relatedIds->count(),
            'customer'         => $this->customerTrackRecord($project),
            'actions'          => $actions,
            'problems'         => $problems,
        ];
    }
    private function customerTrackRecord(Project $project): ?array {
        $projects = DebriefProjectDebrief::whereHas('project', fn ($q) => $q->where('company_id', $project->company_id)->where('id', '!=', $project->id))
            ->with(['project', 'problems', 'positives'])
            ->get()
            ->groupBy('project_id')
            ->map(fn (Collection $group) => $this->projectRow($group));
        if ($projects->isEmpty()) {
            return null;
        }

        $ratios = $projects->map(fn ($p) => $p['facts']['overrun_ratio'])->filter(fn ($r) => $r !== null);
        return [
            'projects'             => $projects->count(),
            'budget_projects'      => $ratios->count(),
            'median_overrun_ratio' => $ratios->isNotEmpty() ? round($ratios->median(), 4) : null,
            'support_hours'        => round($projects->sum(fn ($p) => $p['facts']['hours_support']), 2),
        ];
    }
    private function debriefsInPeriod(array $filters) {
        $query = DebriefProjectDebrief::query()->whereHas('project');
        if (! empty($filters['from_date'])) {
            $query->whereRaw('COALESCE(conducted_at, created_at) >= ?', [$filters['from_date']]);
        }
        if (! empty($filters['to_date'])) {
            $query->whereRaw('COALESCE(conducted_at, created_at) <= ?', [$filters['to_date'].' 23:59:59']);
        }
        return $query;
    }
    private function projectRow(Collection $debriefs): array {
        $project  = $debriefs->first()->project;
        $snapshot = $debriefs->filter(fn ($d) => $d->facts)->sortByDesc('conducted_at')->first()?->facts;

        $problems = [];
        foreach ($debriefs as $debrief) {
            foreach ($debrief->problems as $problem) {
                $row                 = $problems[$problem->id] ?? ['model' => $problem, 'mentions' => 0, 'impact_hours' => 0.0, 'severity' => 'low'];
                $row['mentions']++;
                $row['impact_hours'] = max($row['impact_hours'], (float)$problem->pivot->impact_hours);
                $severity            = $problem->pivot->severity ?? 'medium';
                if (self::SEVERITY_WEIGHTS[$severity] > self::SEVERITY_WEIGHTS[$row['severity']]) {
                    $row['severity'] = $severity;
                }
                $problems[$problem->id] = $row;
            }
        }

        $positives = [];
        foreach ($debriefs as $debrief) {
            foreach ($debrief->positives as $positive) {
                $key             = mb_strtolower(trim($positive->title));
                $row             = $positives[$key] ?? ['model' => $positive, 'mentions' => 0];
                $row['mentions']++;
                $positives[$key] = $row;
            }
        }

        $ratings = $debriefs->pluck('rating')->filter();

        return [
            'project'   => $project,
            'facts'     => $snapshot ?? $project->debriefFacts(),
            'debriefs'  => $debriefs->count(),
            'drafts'    => $debriefs->where('status', 'draft')->count(),
            'rating'    => $ratings->isNotEmpty() ? round($ratings->avg(), 1) : null,
            'problems'  => $problems,
            'positives' => $positives,
        ];
    }
    private function presentProjectRow(array $row): array {
        return [
            'project'        => (clone $row['project'])->setAppends(['class', 'icon', 'state'])->makeHidden(['company', 'net', 'gross', 'net_remaining']),
            'facts'          => DebriefProjectDebrief::presentFacts($row['facts']),
            'debriefs'       => $row['debriefs'],
            'drafts'         => $row['drafts'],
            'rating'         => $row['rating'],
            'problems_count' => count($row['problems']),
            'impact_hours'   => round(array_sum(array_column($row['problems'], 'impact_hours')), 2),
        ];
    }
    private function summary(Collection $projects, Collection $debriefs): array {
        $budget       = $projects->filter(fn ($p) => $p['facts']['overrun_ratio'] !== null);
        $overrunHours = $budget->sum(fn ($p) => max(0, $p['facts']['overrun_hours']));
        $impactHours  = $projects->sum(fn ($p) => array_sum(array_column($p['problems'], 'impact_hours')));

        return [
            'projects'             => $projects->count(),
            'debriefs'             => $debriefs->where('status', 'completed')->count(),
            'drafts'               => $debriefs->where('status', 'draft')->count(),
            'budget_projects'      => $budget->count(),
            'median_overrun_ratio' => $budget->isNotEmpty() ? round($budget->map(fn ($p) => $p['facts']['overrun_ratio'])->median(), 4) : null,
            'overrun_projects'     => $budget->filter(fn ($p) => $p['facts']['overrun_hours'] > 0)->count(),
            'overrun_hours'        => round($overrunHours, 2),
            'impact_hours'         => round($impactHours, 2),
            'open_actions'         => DebriefAction::open()->count(),
            'overdue_actions'      => DebriefAction::overdue()->count(),
        ];
    }
    private function topics(Collection $projects): array {
        $topics = DebriefProblemCategory::orderBy('position')->get()->keyBy('id');
        $result = $topics->map(fn ($topic) => [
            'topic'             => $topic->only(['id', 'name', 'color', 'position']),
            'impact_hours'      => 0.0,
            'negative_projects' => [],
            'positive_projects' => [],
            'items'             => [],
        ])->all();

        foreach ($projects as $project) {
            $avatar = $project['project']->onlyAvatar();
            foreach (['problem' => $project['problems'], 'positive' => $project['positives']] as $type => $rows) {
                foreach ($rows as $row) {
                    $topicId = $row['model']->debrief_problem_category_id;
                    if (! isset($result[$topicId])) {
                        continue;
                    }
                    $bucket                                   = $type === 'problem' ? 'negative_projects' : 'positive_projects';
                    $result[$topicId][$bucket][$avatar['id']] = $avatar;
                    $result[$topicId]['impact_hours'] += $row['impact_hours'] ?? 0;

                    $itemKey = $type.':'.$row['model']->id;
                    $item    = $result[$topicId]['items'][$itemKey] ?? [
                        'type'         => $type,
                        'item'         => $row['model']->only(['id', 'title', 'debrief_problem_category_id', 'side', 'usage_count']),
                        'impact_hours' => 0.0,
                        'severity'     => $row['severity'] ?? null,
                        'projects'     => [],
                    ];
                    $item['impact_hours'] += $row['impact_hours'] ?? 0;
                    $item['projects'][$avatar['id']]     = $avatar;
                    $result[$topicId]['items'][$itemKey] = $item;
                }
            }
        }

        return collect($result)
            ->map(fn ($t) => [
                ...$t,
                'impact_hours'      => round($t['impact_hours'], 2),
                'negative_projects' => array_values($t['negative_projects']),
                'positive_projects' => array_values($t['positive_projects']),
                'items'             => collect($t['items'])
                    ->map(fn ($i) => [...$i, 'impact_hours' => round($i['impact_hours'], 2), 'projects' => array_values($i['projects'])])
                    ->sortBy([
                        [fn ($a, $b) => strcmp($b['type'], $a['type'])],
                        [fn ($a, $b) => $b['impact_hours'] <=> $a['impact_hours']],
                        [fn ($a, $b) => count($b['projects']) <=> count($a['projects'])],
                    ])
                    ->values()
                    ->all(),
            ])
            ->filter(fn ($t) => $t['items'])
            ->sortBy([
                [fn ($a, $b) => $b['impact_hours'] <=> $a['impact_hours']],
                [fn ($a, $b) => count($b['negative_projects']) <=> count($a['negative_projects'])],
                [fn ($a, $b) => count($b['positive_projects']) <=> count($a['positive_projects'])],
            ])
            ->values()
            ->all();
    }
    private function correlations(Collection $projects): array {
        $budget = $projects->filter(fn ($p) => $p['facts']['overrun_ratio'] !== null)->values();
        if ($budget->count() <= self::MIN_CORRELATION_PROJECTS) {
            return [];
        }

        $topics     = DebriefProblemCategory::all()->keyBy('id');
        $candidates = [];
        foreach ($budget as $index => $project) {
            foreach (['problem' => $project['problems'], 'positive' => $project['positives']] as $type => $rows) {
                foreach ($rows as $row) {
                    $topic = $topics->get($row['model']->debrief_problem_category_id);
                    if (! $topic) {
                        continue;
                    }
                    $key                                 = $type.':'.$topic->id;
                    $candidates[$key]['type']            = $type;
                    $candidates[$key]['topic']           = $topic->only(['id', 'name', 'color']);
                    $candidates[$key]['members'][$index] = $index;
                }
            }
        }

        $ratios = $budget->map(fn ($p) => $p['facts']['overrun_ratio']);

        return collect($candidates)
            ->filter(fn ($c) => count($c['members']) >= self::MIN_CORRELATION_PROJECTS && count($c['members']) < $budget->count())
            ->map(function ($c) use ($ratios) {
                $with    = $ratios->only(array_values($c['members']));
                $without = $ratios->except(array_values($c['members']));
                return [
                    'type'                  => $c['type'],
                    'topic'                 => $c['topic'],
                    'projects_with'         => $with->count(),
                    'projects_without'      => $without->count(),
                    'overrun_ratio_with'    => round($with->median(), 4),
                    'overrun_ratio_without' => round($without->median(), 4),
                    'delta'                 => round($with->median() - $without->median(), 4),
                    'is_solid'              => $with->count() >= self::SOLID_CORRELATION_PROJECTS,
                ];
            })
            ->sortBy([
                [fn ($a, $b) => $b['is_solid'] <=> $a['is_solid']],
                [fn ($a, $b) => abs($b['delta']) <=> abs($a['delta'])],
            ])
            ->take(8)
            ->values()
            ->all();
    }
    private function customers(Collection $projects): array {
        $groups    = $projects->groupBy(fn ($p) => $p['project']->company_id);
        $companies = Company::whereIn('id', $groups->keys())->get()->keyBy('id');

        return $groups
            ->map(function (Collection $group, $companyId) use ($companies) {
                $budget  = $group->filter(fn ($p) => $p['facts']['overrun_ratio'] !== null);
                $ratings = $group->pluck('rating')->filter();
                return [
                    'company'              => $companies->get($companyId)?->onlyAvatar(),
                    'projects'             => $group->count(),
                    'median_overrun_ratio' => $budget->isNotEmpty() ? round($budget->map(fn ($p) => $p['facts']['overrun_ratio'])->median(), 4) : null,
                    'support_hours'        => round($group->sum(fn ($p) => $p['facts']['hours_support']), 2),
                    'rating'               => $ratings->isNotEmpty() ? round($ratings->avg(), 1) : null,
                    'customer_negatives'   => $group->sum(fn ($p) => collect($p['problems'])->filter(fn ($r) => $r['model']->side === 'customer')->count()),
                    'customer_positives'   => $group->sum(fn ($p) => collect($p['positives'])->filter(fn ($r) => $r['model']->side === 'customer')->count()),
                ];
            })
            ->filter(fn ($c) => $c['company'])
            ->sortByDesc(fn ($c) => $c['median_overrun_ratio'] ?? -INF)
            ->values()
            ->all();
    }
}
