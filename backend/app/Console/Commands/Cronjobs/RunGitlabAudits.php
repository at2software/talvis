<?php

namespace App\Console\Commands\Cronjobs;

use App\Console\Attributes\AdminCommand;
use App\Enums\CommandGroup;
use App\Enums\CommandRun;
use App\Http\Controllers\PluginGitController;
use App\Models\GitlabAuditProject;
use Illuminate\Console\Command;

#[AdminCommand(CommandGroup::Sync, CommandRun::Confirm)]
class RunGitlabAudits extends Command {
    protected $signature   = 'cron:gitlab-audits';
    protected $description = 'Retries the audit jobs of each audit project\'s latest deployment pipeline when its cron is due, and mails failed audit results';

    public function handle(PluginGitController $git) {
        GitlabAuditProject::where('last_result', GitlabAuditProject::RESULT_PENDING)->get()
            ->each(function (GitlabAuditProject $project) use ($git) {
                if ($result = $project->collectResult($git)) {
                    $this->line("{$project->namespace_with_path}: {$result}");
                }
            });

        GitlabAuditProject::whereNotNull('cron')->get()
            ->filter(fn (GitlabAuditProject $project) => $project->isDue())
            ->each(function (GitlabAuditProject $project) use ($git) {
                $project->runAudit($git);
                $this->line("{$project->namespace_with_path}: {$project->last_status}");
            });
    }
}
