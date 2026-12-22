<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

class DebriefAction extends BaseModel {
    use SoftDeletes;

    protected $table    = 'debrief_actions';
    protected $fillable = ['debrief_project_debrief_id', 'debrief_problem_id', 'title', 'assigned_user_id', 'due_at', 'done_at', 'effect'];
    protected $appends  = ['class', 'icon'];
    protected $touches  = ['debrief'];

    protected function casts(): array {
        return [
            'due_at'  => 'date:Y-m-d',
            'done_at' => 'datetime',
        ];
    }
    public function debrief() {
        return $this->belongsTo(DebriefProjectDebrief::class, 'debrief_project_debrief_id');
    }
    public function problem() {
        return $this->belongsTo(DebriefProblem::class, 'debrief_problem_id');
    }
    public function assignedUser() {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
    public function scopeOpen($query) {
        return $query->whereNull('done_at');
    }
    public function scopeOverdue($query) {
        return $query->open()->whereNotNull('due_at')->where('due_at', '<', now()->startOfDay());
    }
    public function scopeForProjects($query, $projectIds) {
        return $query->whereHas('debrief', fn ($q) => $q->whereIn('project_id', $projectIds));
    }
}
