<?php

namespace App\Http\Controllers;

use App\Services\TeamStatisticsService;

class TeamMonitorController extends Controller {
    public function index() {
        $users       = TeamStatisticsService::getTeamMonitorData();
        $lastRefresh = now()->format('H:i:s');
        return view('team-monitor', compact('users', 'lastRefresh'));
    }
}
