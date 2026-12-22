<?php

namespace App\Queries;

use App\Models\Project;
use Carbon\Carbon;

class ProjectDebriefFactsQuery {
    public function __construct(private Project $project) {}

    public function get(): array {
        $project    = $this->project;
        $startedAt  = $project->started_at ? Carbon::parse($project->started_at) : null;
        $finishedAt = $project->finished_at ? Carbon::parse($project->finished_at) : null;
        $deadline   = $project->deadline_at ?? $project->due_at;
        $deadline   = $deadline ? Carbon::parse($deadline) : null;

        $foci            = $project->foci();
        $hoursDelivery   = (float)($finishedAt ? (clone $foci)->where('started_at', '<=', $finishedAt)->sum('duration') : $foci->sum('duration'));
        $hoursSupport    = (float)($finishedAt ? (clone $foci)->where('started_at', '>', $finishedAt)->sum('duration') : 0);
        $hoursEstimated  = $project->is_time_based ? null : ((float)$project->work_estimated ?: null);
        $overrunHours    = $hoursEstimated ? $hoursDelivery - $hoursEstimated : null;
        $net             = $project->netUnmasked();
        $hoursTotal      = $hoursDelivery + $hoursSupport;

        return [
            'is_time_based'   => (bool)$project->is_time_based,
            'hours_estimated' => $hoursEstimated,
            'hours_delivery'  => round($hoursDelivery, 2),
            'hours_support'   => round($hoursSupport, 2),
            'overrun_hours'   => $overrunHours === null ? null : round($overrunHours, 2),
            'overrun_ratio'   => $overrunHours === null ? null : round($overrunHours / $hoursEstimated, 4),
            'started_at'      => $startedAt?->toDateString(),
            'finished_at'     => $finishedAt?->toDateString(),
            'duration_days'   => $startedAt && $finishedAt ? (int)$startedAt->diffInDays($finishedAt) : null,
            'deadline_at'     => $deadline?->toDateString(),
            'delay_days'      => $deadline && $finishedAt ? (int)$deadline->copy()->startOfDay()->diffInDays($finishedAt->copy()->startOfDay(), false) : null,
            'net'             => $net ? round($net, 2) : null,
            'hourly_rate'     => $net && $hoursTotal > 0 ? round($net / $hoursTotal, 2) : null,
            'captured_at'     => now()->toIso8601String(),
        ];
    }
}
