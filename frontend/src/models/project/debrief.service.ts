import { Service } from '@angular/core';
import { Observable, map, tap } from 'rxjs';
import { TalvisHttpService } from '@models/http/http.talvis';
import { Dictionary } from '@constants/constants';
import { DebriefProblemCategory } from './debrief-problem-category.model';
import { DebriefProblem } from './debrief-problem.model';
import { DebriefProjectDebrief } from './debrief-project-debrief.model';
import { DebriefPositive } from './debrief-positive.model';
import { Company } from '@models/company/company.model';
import { Project } from './project.model';
import { DebriefAction } from './debrief-action.model';
import { DebriefFactsDto, DebriefInsightsDto, DebriefLessonsDto } from '@models/_core/api-response';

export type DebriefInsights = DebriefInsightsDto<Project, DebriefProblem | DebriefPositive, DebriefProblemCategory, Company, DebriefAction>;

@Service()
export class DebriefService extends TalvisHttpService<DebriefProjectDebrief> {
    public apiPath = 'debriefs';
    override readonly model = DebriefProjectDebrief;

    indexCategories = () => this.aget('debriefs/categories', {}, DebriefProblemCategory).pipe(tap(topics => DebriefProblemCategory.topics.set(topics)));

    indexProblems = (filters?: Dictionary) => this.paginate('debriefs/problems', filters, DebriefProblem);
    searchProblems = (q: string, categoryId?: string) => this.aget('debriefs/problems', categoryId ? { q, category_id: categoryId, limit: 20 } : { q, limit: 20 }, DebriefProblem);
    storeProblem = (data: Partial<DebriefProblem>) => this.post('debriefs/problems', data, DebriefProblem);
    showProblem = (id: string) => this.get(`debriefs/problems/${id}`, {});
    updateProblem = (id: string, data: Partial<DebriefProblem>) => this.put(`debriefs/problems/${id}`, data, DebriefProblem);
    destroyProblem = (id: string) => this.delete(`debriefs/problems/${id}`);

    indexDebriefs = (filters?: Dictionary) => this.paginate('debriefs', filters);
    indexProjectDebriefs = (projectId: string) => this.aget(`projects/${projectId}/debriefs`, {}, DebriefProjectDebrief);
    createProjectDebrief = (projectId: string) => this.post(`projects/${projectId}/debriefs`, {}, DebriefProjectDebrief);
    updateDebrief = (id: string, data: Partial<DebriefProjectDebrief>) => this.put(`debriefs/${id}`, data, DebriefProjectDebrief);
    deleteDebrief = (id: string) => this.delete(`debriefs/${id}`);

    attachProblem = (debriefId: string, problemId: string, severity?: string, contextNotes?: string) =>
        this.post(
            `debriefs/${debriefId}/problems`,
            {
                debrief_problem_id: problemId,
                severity,
                context_notes: contextNotes,
            },
            DebriefProjectDebrief,
        );

    updateDebriefProblem = (debriefId: string, problemId: string, data: { severity?: string; impact_hours?: number | null; context_notes?: string | null }) =>
        this.put(`debriefs/${debriefId}/problems/${problemId}`, data, DebriefProjectDebrief);

    detachProblem = (debriefId: string, problemId: string) => this.delete(`debriefs/${debriefId}/problems/${problemId}`);
    detachPositive = (debriefId: string, positiveId: string) => this.delete(`debriefs/${debriefId}/positives/${positiveId}`);

    searchPositives = (q: string) => this.aget('debriefs/positives/search', { q }, DebriefPositive);
    storePositive = (debriefId: string, data: Partial<DebriefPositive>) => this.post(`debriefs/${debriefId}/positives`, data, DebriefPositive);
    updatePositive = (id: string, data: Partial<DebriefPositive>) => this.put(`debriefs/positives/${id}`, data, DebriefPositive);
    destroyPositive = (id: string) => this.delete(`debriefs/positives/${id}`);

    combineProblems = (keepId: string, mergeIds: string[], title: string) => this.post('debriefs/problems/combine', { keep_id: keepId, merge_ids: mergeIds, title });
    combinePositives = (ids: string[], title: string) => this.post('debriefs/positives/combine', { ids, title });

    showProjectFacts = (projectId: string): Observable<DebriefFactsDto> => this.get(`projects/${projectId}/debriefs/facts`, {}, Object);

    showProjectLessons = (projectId: string): Observable<DebriefLessonsDto<DebriefAction>> =>
        this.get(`projects/${projectId}/debriefs/lessons`, {}, Object).pipe(
            map((raw: DebriefLessonsDto) => ({ ...raw, actions: raw.actions.map(a => DebriefAction.fromJson(a)) })),
        );

    showInsights = (filters?: Dictionary): Observable<DebriefInsights> =>
        this.get('debriefs/insights', filters, Object).pipe(
            map((raw: DebriefInsightsDto) => {
                const projects = new Map<string, Project>();
                const project = (json: Dictionary) => {
                    const id = json.id as string;
                    if (!projects.has(id)) projects.set(id, Project.fromJson(json));
                    return projects.get(id)!;
                };
                return {
                    ...raw,
                    projects: raw.projects.map(row => ({ ...row, project: project(row.project) })),
                    topics: raw.topics.map(row => ({
                        ...row,
                        topic: DebriefProblemCategory.fromJson(row.topic),
                        negative_projects: row.negative_projects.map(project),
                        positive_projects: row.positive_projects.map(project),
                        items: row.items.map(item => ({
                            ...item,
                            item: item.type === 'problem' ? DebriefProblem.fromJson(item.item) : DebriefPositive.fromJson(item.item),
                            projects: item.projects.map(project),
                        })),
                    })),
                    customers: raw.customers.map(row => ({ ...row, company: Company.fromJson(row.company) })),
                    actions: raw.actions.map(a => DebriefAction.fromJson(a)),
                };
            }),
        );

    storeAction = (debriefId: string, data: Partial<DebriefAction>) => this.post(`debriefs/${debriefId}/actions`, data, DebriefAction);
}
