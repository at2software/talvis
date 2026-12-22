import { Component, inject, input, linkedSignal, output } from '@angular/core';
import { NgbDropdownModule, NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { Observable } from 'rxjs';
import { DebriefService } from '@models/project/debrief.service';
import { DebriefAction, DebriefActionEffect } from '@models/project/debrief-action.model';
import { DebriefProjectDebrief } from '@models/project/debrief-project-debrief.model';
import { DebriefProblem } from '@models/project/debrief-problem.model';
import { User } from '@models/user/user.model';
import { Nx } from '@app/nx/nx.directive';
import { AvatarComponent } from '@shards/avatar/avatar.component';

@Component({
    selector: 'debrief-action-list',
    imports: [NgbDropdownModule, NgbTooltipModule, Nx, AvatarComponent],
    templateUrl: './debrief-action-list.component.html',
    styleUrls: ['./debrief-action-list.component.scss'],
})
export class DebriefActionListComponent {
    debrief = input.required<DebriefProjectDebrief>();
    problem = input<DebriefProblem>();
    users = input<User[]>([]);
    readonly = input(false);
    changed = output<void>();

    readonly actions = linkedSignal(() => this.debrief().debrief_actions.filter(a => this.#inScope(a)));

    #service = inject(DebriefService);

    add(event: Event) {
        const input = event.target as HTMLInputElement;
        const title = input.value.trim();
        if (!title) return;
        input.value = '';
        this.#service.storeAction(this.debrief().id, { title, debrief_problem_id: this.problem()?.id }).subscribe(action => {
            this.debrief().debrief_actions = [...this.debrief().debrief_actions, action];
            this.actions.update(list => [...list, action]);
            this.changed.emit();
        });
    }

    toggleDone(action: DebriefAction) {
        this.#apply(action.toggleDone());
    }

    setEffect(action: DebriefAction, effect: DebriefActionEffect) {
        this.#apply(action.setEffect(effect));
    }

    assign(action: DebriefAction, user: User | null) {
        this.#apply(action.update({ assigned_user_id: user?.id ?? null }));
    }

    setDue(action: DebriefAction, event: Event) {
        this.#apply(action.update({ due_at: (event.target as HTMLInputElement).value || null }));
    }

    onActionsResolved() {
        const remaining = new Set(this.actions());
        this.debrief().debrief_actions = this.debrief().debrief_actions.filter(a => !this.#inScope(a) || remaining.has(a));
        this.actions.update(list => [...list]);
        this.changed.emit();
    }

    #inScope(action: DebriefAction): boolean {
        const problem = this.problem();
        return problem ? action.debrief_problem_id == problem.id : !action.debrief_problem_id;
    }

    #apply(request: Observable<unknown>) {
        request.subscribe(() => {
            this.actions.update(list => [...list]);
            this.changed.emit();
        });
    }
}
