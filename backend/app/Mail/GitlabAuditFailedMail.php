<?php

namespace App\Mail;

use App\Models\GitlabAuditProject;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class GitlabAuditFailedMail extends Mailable {
    use Queueable, SerializesModels;

    public function __construct(public GitlabAuditProject $audit) {}

    public function envelope(): Envelope {
        return new Envelope(
            subject: "[TALVIS] Security audit failed: {$this->audit->project_name}",
        );
    }
    public function content(): Content {
        return new Content(
            view: 'mail.gitlab-audit-failed',
            with: [
                'audit'       => $this->audit,
                'company'     => $this->audit->company,
                'pipelineUrl' => $this->audit->pipelineUrl(),
                'projectUrl'  => $this->audit->gitlab_url.$this->audit->namespace_with_path,
                'failedJobs'  => $this->audit->last_failed_jobs ?? [],
            ],
        );
    }
}
