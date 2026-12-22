<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

class TeamStatisticsService {
    private const TEAM_MONITOR_FIELDS = [
        'id', 'current_focus_id', 'availability', 'is_sick', 'is_on_vacation',
        'focus_name', 'focus_color', 'focus_icon',
        'workinfo', 'average', 'averageClass', 'required_hours',
    ];

    public static function getTeamStatus() {
        return User::whereEmployed()
            ->with(['current_focus', 'activeVacations', 'active_sick_notes', 'activeEmployments'])
            ->get()
            ->map(function ($user) {
                $currentFocus = $user->current_focus ? [
                    'id'    => $user->current_focus->id,
                    'icon'  => $user->current_focus->icon,
                    'name'  => $user->current_focus->name,
                    'color' => $user->current_focus->color,
                    'class' => $user->current_focus->class,
                ] : null;
                if (is_a($user->current_focus, Project::class)) {
                    $currentFocus['is_time_based'] = $user->current_focus->is_time_based;
                    $currentFocus['is_internal']   = $user->current_focus->is_internal;
                }
                return [
                    'id'                  => $user->id,
                    'name'                => $user->name,
                    'email'               => $user->email,
                    'work_zip'            => $user->work_zip,
                    'availability_status' => $user->availability_status,
                    'is_sick'             => $user->is_sick,
                    'is_on_vacation'      => $user->is_on_vacation,
                    'current_focus'       => $currentFocus,
                    'activeVacations'     => $user->activeVacations->map(fn ($v) => [
                        'id'         => $v->id,
                        'started_at' => $v->started_at,
                        'ended_at'   => $v->ended_at,
                    ]),
                    'active_sick_notes' => $user->active_sick_notes->map(fn ($s) => [
                        'id'         => $s->id,
                        'started_at' => $s->started_at,
                        'ended_at'   => $s->ended_at,
                    ]),
                ];
            })->values();
    }
    public static function getTeamMonitorData(): Collection {
        return User::whereEmployed()
            ->with(['current_focus', 'activeVacations', 'active_sick_notes', 'activeEmployments'])
            ->get()
            ->each(function (User $user) {
                $focusData          = $user->getFocusDisplayData();
                $user->focus_name   = $focusData['focus_name'];
                $user->focus_color  = $focusData['focus_color'];
                $user->availability = $focusData['availability'];
                $user->focus_icon   = $user->current_focus?->icon ?? null;

                $work                 = WorkingTimeService::getWorkingTimeFor($user);
                $user->workinfo       = $work['workinfo'];
                $user->average        = $work['average'];
                $user->averageClass   = $work['averageClass'];
                $user->required_hours = $work['required_hours'];
            })
            ->sortByDesc('availability_status')
            ->values();
    }
    public static function getTeamMonitorPayload(): Collection {
        return self::getTeamMonitorData()->map->only(self::TEAM_MONITOR_FIELDS);
    }
}
