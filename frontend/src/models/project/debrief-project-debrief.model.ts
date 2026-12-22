import { Serializable } from '@models/_core/serializable';
import { Project } from './project.model';
import { User } from '@models/user/user.model';
import { DebriefProblem } from './debrief-problem.model';
import { DebriefPositive } from './debrief-positive.model';
import { computed } from '@angular/core';
import { Type } from '@models/_core/hydrate';
import { Model } from '@constants/model/type-discriminators';
import { DebriefFactsDto } from '@models/_core/api-response';
import { DebriefAction } from './debrief-action.model';

@Model('DebriefProjectDebrief')
export class DebriefProjectDebrief extends Serializable {
    static override API_PATH = (): string => 'debriefs';
    static override DB_TABLE_NAME = (): string => 'debrief_project_debriefs';

    project_id: string = '';
    conducted_by_user_id?: string;
    conducted_at?: string;
    summary_notes?: string;
    rating?: number;
    status: 'draft' | 'completed' = 'draft';
    debriefed_user_id?: string;
    metrics?: DebriefFactsDto;

    @Type(()=>Project) project!: Project;
    @Type(()=>User) conducted_by?: User;
    @Type(()=>User) debriefed_user?: User;
    @Type(()=>DebriefAction) debrief_actions: DebriefAction[] = [];
    
    #problems: DebriefProblem[] = [];
    get problems(): DebriefProblem[] { return this.#problems; }
    set problems(values: unknown[]) {
        if (!Array.isArray(values)) return;
        this.#problems = values.map((v) => DebriefProblem.fromJson(v));
        this.#problems.forEach(p => p._parent.set(this));
    }

    #positives: DebriefPositive[] = [];
    get positives(): DebriefPositive[] { return this.#positives; }
    set positives(values: unknown[]) {
        if (!Array.isArray(values)) return;
        this.#positives = values.map((v) => DebriefPositive.fromJson(v));
        this.#positives.forEach(p => p._parent.set(this));
    }

    isCompleted = computed((): boolean => { this.snapshot(); return this.status === 'completed'; });
    isDraft = computed((): boolean => { this.snapshot(); return this.status === 'draft'; });

    impactHours(): number {
        return this.problems.reduce((sum, p) => sum + (p.impactHours() ?? 0), 0);
    }

    actionsFor(problem: DebriefProblem): DebriefAction[] {
        return this.debrief_actions.filter(a => a.debrief_problem_id == problem.id);
    }
}
