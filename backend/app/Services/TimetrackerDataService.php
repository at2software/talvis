<?php

namespace App\Services;

use App\Enums\InvoiceItemType;
use App\Enums\MilestoneState;
use App\Models\Assignment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class TimetrackerDataService {
    const GLOBAL_LOADERS  = ['id', 'name', 'color', 'latest_focus', 'target', 'is_subscribed', 'icon', 'company_name'];
    const PROJECT_LOADERS = ['progress', 'hours_invested'];
    const TARGET_PROJECT  = 'project_id';
    const TARGET_COMPANY  = 'company_id';

    public function mapProjects($collection): array {
        $projects = $collection
            ->with('latest_focus', 'pluginLinks', 'hoursInvestedSum')
            ->get()
            ->filter(function ($_) {
                $_->is_in_warranty = $_->isInWarranty();
                return $_->isTrackable();
            });
        $projects->reject->is_time_based->load(['invoiceItems' => fn ($q) => $q
            ->whereType(InvoiceItemType::Default)
            ->withSum('foci', 'duration')
            ->with('milestones:id,state,name,started_at'),
        ]);
        $assignments = $this->assignmentsOf($projects);

        return $projects
            ->map(function ($_) use ($assignments) {
                foreach (self::PROJECT_LOADERS as $key) {
                    $_->{$key};
                }
                $_->latest_focus       = $_->latest_focus ? $_->latest_focus->only(['started_at', 'comment']) : null;
                $_->is_project         = true;
                $_->needs_progress_bar = $_->isBudgetBased();
                $_->target             = self::TARGET_PROJECT;
                if (! $_->is_time_based) {
                    $_->items = $_->invoiceItems
                        ->reject(fn ($item) => $item->milestones->isNotEmpty() &&
                            $item->milestones->every(fn ($milestone) => ($milestone->started_at && $milestone->started_at->isFuture()) ||
                                $milestone->state == MilestoneState::DONE
                            )
                        )
                        ->values()
                        ->map(function ($item) {
                            $item->milestones->withoutAppends();
                            return $item->only(['id', 'text', 'foci_sum', 'assumed_workload', 'milestones']);
                        });
                }
                $_->is_internal   = $_->is_internal ? 1 : 0;
                $_->is_time_based = $_->is_time_based ? 1 : 0;
                $_->is_subscribed = $assignments->has($_->id);

                if ($assignment = $assignments->get($_->id)) {
                    $_->hours_planned = $assignment->hours_planned;
                }
                return $_;
            })
            ->map->only([...self::GLOBAL_LOADERS, ...self::PROJECT_LOADERS,
                'project_manager_id', 'due_at', 'deadline_at', 'pluginLinks', 'needs_progress_bar',
                'state', 'finished_state', 'progress', 'is_internal', 'is_time_based', 'items', 'work_estimated', 'hours_planned', 'has_time_budget',
                'is_in_warranty', 'warranty_until'])
            ->all();
    }
    public function mapCompanies($collection): array {
        $companies   = $collection->with('latest_focus')->get();
        $assignments = $this->assignmentsOf($companies);

        return $companies
            ->map(function ($_) use ($assignments) {
                $_->color         = $_->accepts_support ? '#00C9A7' : '#FF6700';
                $_->is_project    = false;
                $_->company_name  = ($_->accepts_support ? 'Support' : 'Unbezahlt');
                $_->target        = self::TARGET_COMPANY;
                $_->latest_focus  = $_->latest_focus ? $_->latest_focus->only(['started_at', 'comment']) : null;
                $_->is_subscribed = count(request()->user()->assigned_companies->filter(fn ($company) => $company->id == $_->id)) > 0;

                if ($assignment = $assignments->get($_->id)) {
                    $_->hours_planned = $assignment->hours_planned;
                }
                return $_;
            })
            ->map->only([...self::GLOBAL_LOADERS, 'hours_planned', 'has_time_budget'])
            ->all();
    }
    private function assignmentsOf(Collection $parents): Collection {
        if ($parents->isEmpty()) {
            return new Collection;
        }
        return Assignment::without(['avgHpdParam', 'roles'])
            ->where('parent_type', $parents->first()::class)
            ->whereIn('parent_id', $parents->modelKeys())
            ->whereAssignee(Auth::user())
            ->get()
            ->keyBy('parent_id');
    }
}
