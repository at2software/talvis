<h2 style="color: #dc2626;">Security audit failed: {{ $audit->project_name }}</h2>

<p>The scheduled TALVIS security audit of the latest <strong>{{ $audit->environment }}</strong> deployment found problems:</p>

<table style="margin: 20px 0; border-collapse: collapse;">
    <tr>
        <td style="padding: 8px; font-weight: bold; background: #f3f4f6;">Repository:</td>
        <td style="padding: 8px;"><a href="{{ $projectUrl }}">{{ $audit->namespace_with_path }}</a></td>
    </tr>
    @if($company)
    <tr>
        <td style="padding: 8px; font-weight: bold; background: #f3f4f6;">Customer:</td>
        <td style="padding: 8px;">{{ $company->name }}</td>
    </tr>
    @endif
    @if($pipelineUrl)
    <tr>
        <td style="padding: 8px; font-weight: bold; background: #f3f4f6;">Pipeline:</td>
        <td style="padding: 8px;"><a href="{{ $pipelineUrl }}">#{{ $audit->last_pipeline_id }}</a></td>
    </tr>
    @endif
    <tr>
        <td style="padding: 8px; font-weight: bold; background: #f3f4f6;">Failed jobs:</td>
        <td style="padding: 8px;">
            @foreach($failedJobs as $job)
                <a href="{{ $projectUrl }}/-/jobs/{{ $job['id'] }}" style="color: #dc2626;">{{ $job['name'] }}</a> ({{ $job['status'] }})<br>
            @endforeach
        </td>
    </tr>
</table>

<p style="margin-top: 20px; color: #6b7280;">
    This is an automated notification from TALVIS security audits.<br>
    You are receiving this because you manage a project linked to this repository, or no linked project has a project manager and you are an administrator.
</p>
