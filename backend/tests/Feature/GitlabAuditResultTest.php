<?php

namespace Tests\Feature;

use App\Http\Controllers\PluginGitController;
use App\Mail\GitlabAuditFailedMail;
use App\Models\GitlabAuditProject;
use App\Models\PluginLink;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class GitlabAuditResultTest extends TestCase {
    use DatabaseTransactions;

    private const GITLAB_URL        = 'https://git.example.com/';
    private const GITLAB_PROJECT_ID = 987654;
    private const PIPELINE_ID       = 4242;

    private GitlabAuditProject $audit;

    protected function setUp(): void {
        parent::setUp();
        Mail::fake();
        $this->audit = GitlabAuditProject::create([
            'gitlab_url'          => self::GITLAB_URL,
            'namespace_with_path' => 'acme/shop',
            'project_name'        => 'shop',
            'gitlab_project_id'   => self::GITLAB_PROJECT_ID,
            'environment'         => 'production',
            'cron'                => '0 0 * * 0',
            'jobs'                => ['vuln_scan', 'npm-audit'],
        ]);
        $this->audit->forceFill(['last_status' => GitlabAuditProject::STATUS_RETRIED, 'last_pipeline_id' => self::PIPELINE_ID, 'last_result' => GitlabAuditProject::RESULT_PENDING])->save();
    }
    private function git(array $jobs): PluginGitController {
        $git = Mockery::mock(PluginGitController::class);
        $git->allows('env')->with('URL')->andReturn(self::GITLAB_URL);
        $git->allows('getPipelineJobs')->with(self::GITLAB_PROJECT_ID, self::PIPELINE_ID)->andReturn($jobs);
        return $git;
    }
    private function userWithEmail(string $email): User {
        return User::factory()->create(['email' => $email, 'vcard' => "BEGIN:VCARD\nVERSION:3.0\nFN:Test User\nEMAIL:{$email}\nEND:VCARD"]);
    }
    private function job(int $id, string $name, string $status): array {
        return ['id' => $id, 'name' => $name, 'status' => $status];
    }
    private function linkProjectManagedBy(User $manager): void {
        $project = Project::factory()->create(['project_manager_id' => $manager->id]);
        PluginLink::create(['type' => 'git', 'url' => self::GITLAB_URL.'projects/'.self::GITLAB_PROJECT_ID, 'parent_type' => Project::class, 'parent_id' => $project->id]);
    }
    public function test_result_stays_pending_while_an_audit_job_runs(): void {
        $result = $this->audit->collectResult($this->git([$this->job(1, 'vuln_scan', 'failed'), $this->job(2, 'npm-audit', 'running')]));

        $this->assertNull($result);
        $this->assertSame(GitlabAuditProject::RESULT_PENDING, $this->audit->fresh()->last_result);
        Mail::assertNothingSent();
    }
    public function test_passed_audit_sends_no_mail(): void {
        $result = $this->audit->collectResult($this->git([$this->job(1, 'vuln_scan', 'success'), $this->job(2, 'npm-audit', 'success'), $this->job(3, 'deploy', 'failed')]));

        $this->assertSame(GitlabAuditProject::RESULT_PASSED, $result);
        Mail::assertNothingSent();
    }
    public function test_failed_audit_mails_the_project_manager_once(): void {
        $manager = $this->userWithEmail('audit-pm@talvis.test');
        $this->linkProjectManagedBy($manager);
        $git = $this->git([$this->job(1, 'vuln_scan', 'failed'), $this->job(2, 'npm-audit', 'success')]);

        $this->assertSame(GitlabAuditProject::RESULT_FAILED, $this->audit->collectResult($git));
        $this->assertNull($this->audit->collectResult($git));

        $this->assertSame([['id' => 1, 'name' => 'vuln_scan', 'status' => 'failed']], $this->audit->fresh()->last_failed_jobs);
        Mail::assertSentCount(1);
        Mail::assertSent(GitlabAuditFailedMail::class, fn (GitlabAuditFailedMail $mail) => $mail->hasTo('audit-pm@talvis.test'));
    }
    public function test_failed_audit_without_linked_project_mails_the_admins(): void {
        $admin = $this->userWithEmail('audit-admin@talvis.test');
        $admin->assignRole('admin');

        $this->audit->collectResult($this->git([$this->job(1, 'vuln_scan', 'failed'), $this->job(2, 'npm-audit', 'success')]));

        Mail::assertSent(GitlabAuditFailedMail::class, fn (GitlabAuditFailedMail $mail) => $mail->hasTo('audit-admin@talvis.test'));
    }
}
