import { computed } from '@angular/core';
import { Serializable } from '@models/_core/serializable';
import { NxAction, NxActionType } from '@models/_core/nx.actions';
import { Type } from '@models/_core/hydrate';
import { Model } from '@constants/model/type-discriminators';
import { dayjs } from '@constants/date/dates';
import { User } from '@models/user/user.model';
import { DebriefProblem } from './debrief-problem.model';
import { DebriefProjectDebrief } from './debrief-project-debrief.model';

export type DebriefActionEffect = 'helped' | 'no_effect';

@Model('DebriefAction')
export class DebriefAction extends Serializable {
    static override API_PATH = (): string => 'debriefs/actions';
    static override DB_TABLE_NAME = (): string => 'debrief_actions';

    title: string = '';
    debrief_project_debrief_id: string = '';
    debrief_problem_id?: string;
    assigned_user_id?: string;
    due_at?: string;
    done_at?: string;
    effect?: DebriefActionEffect;

    @Type(() => DebriefProblem) problem?: DebriefProblem;
    @Type(() => User) assigned_user?: User;
    @Type(() => DebriefProjectDebrief) debrief?: DebriefProjectDebrief;

    isDone = computed((): boolean => !!this.snapshot().done_at);
    isOverdue = computed((): boolean => {
        const { done_at, due_at } = this.snapshot();
        return !done_at && !!due_at && dayjs(due_at as string).isBefore(dayjs(), 'day');
    });

    toggleDone = () => this.update({ done: !this.isDone() });
    setEffect = (effect: DebriefActionEffect | null) => this.update({ effect: this.effect === effect ? null : effect });

    protected override buildActions(): NxAction[] {
        return [
            {
                title: $localize`:@@i18n.debrief.actionMarkDone:mark as done`,
                on: () => !this.isDone(),
                action: () => this.toggleDone(),
                type: NxActionType.Update,
            },
            {
                title: $localize`:@@i18n.debrief.actionReopen:reopen`,
                on: () => this.isDone(),
                action: () => this.toggleDone(),
                type: NxActionType.Update,
            },
            {
                title: $localize`:@@i18n.debrief.actionHelped:it helped`,
                on: () => this.isDone(),
                action: () => this.setEffect('helped'),
                type: NxActionType.Update,
            },
            {
                title: $localize`:@@i18n.debrief.actionNoEffect:no effect`,
                on: () => this.isDone(),
                action: () => this.setEffect('no_effect'),
                type: NxActionType.Update,
            },
            {
                title: $localize`:@@i18n.common.delete:delete`,
                action: () => this.delete(),
                type: NxActionType.Destructive,
                group: true,
                hotkey: 'CTRL+DELETE',
            },
        ];
    }
}
