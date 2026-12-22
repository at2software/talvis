import { Component, computed, inject, linkedSignal, signal } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { NgxDaterangepickerMd } from 'ngx-daterangepicker-material';
import { DebriefService } from '@models/project/debrief.service';
import { DebriefAction } from '@models/project/debrief-action.model';
import { ToolbarComponent } from '@app/app/toolbar/toolbar.component';
import { Nx } from '@app/nx/nx.directive';
import { AvatarComponent } from '@shards/avatar/avatar.component';
import { SpinnerComponent } from '@shards/spinner/spinner.component';
import { StatCardComponent } from '@shards/stat-card/stat-card.component';
import { EmptyStateComponent } from '@shards/empty-state/empty-state.component';
import { modelResource } from '@models/http/model-resource';
import { dayjs, Dayjs } from '@constants/date/dates';
import { Dictionary } from '@constants/constants';
import { DebriefDeviationComponent, formatDeviation } from '@app/projects/_shards/debrief-deviation/debrief-deviation.component';
import { DebriefTopicBadgeComponent } from '@app/projects/_shards/debrief-topic-badge/debrief-topic-badge.component';
import { StarRatingComponent } from '@shards/star-rating/star-rating.component';

@Component({
    selector: 'projects-debriefing',
    imports: [DatePipe, DecimalPipe, FormsModule, NgbTooltipModule, NgxDaterangepickerMd, Nx, AvatarComponent, ToolbarComponent, SpinnerComponent, StatCardComponent, EmptyStateComponent, DebriefDeviationComponent, DebriefTopicBadgeComponent, StarRatingComponent],
    templateUrl: './projects-debriefing.component.html',
    styleUrls: ['./projects-debriefing.component.scss'],
})
export class ProjectsDebriefingComponent {
    readonly formatDeviation = formatDeviation;
    readonly debriefsLabel = $localize`:@@i18n.debrief.debriefsLabel:debriefs`;
    readonly draftsLabel = $localize`:@@i18n.debrief.draftsLabel:in draft`;
    readonly overdueLabel = $localize`:@@i18n.debrief.overdueLabel:overdue`;

    mentionedLabel = (count: number) => $localize`:@@i18n.debrief.corrMentioned:mentioned · ${count}:count: projects`;
    notMentionedLabel = (count: number) => $localize`:@@i18n.debrief.corrNotMentioned:not mentioned · ${count}:count: projects`;
    medianHint = (count: number) => $localize`:@@i18n.debrief.medianHint:median of ${count}:count: fixed-price projects`;
    explainedHint = (hours: number, projects: number) => $localize`:@@i18n.debrief.explainedKpiHint:${projects}:projects: projects over · ${Math.round(hours)}:hours: h explained`;

    period = signal<{ startDate: Dayjs; endDate: Dayjs }>({ startDate: dayjs().subtract(12, 'months'), endDate: dayjs() });

    ranges = {
        'This year': [dayjs().startOf('year'), dayjs().endOf('year')],
        'Last year': [dayjs().subtract(1, 'year').startOf('year'), dayjs().subtract(1, 'year').endOf('year')],
        'Last 3 years': [dayjs().subtract(3, 'year'), dayjs()],
        All: [dayjs('2000-01-01'), dayjs()],
    } satisfies Dictionary<[Dayjs, Dayjs]>;

    #service = inject(DebriefService);

    readonly #filters = computed<Dictionary>(() => {
        const { startDate, endDate } = this.period() ?? {};
        return {
            ...(startDate ? { from_date: startDate.format('YYYY-MM-DD') } : {}),
            ...(endDate ? { to_date: endDate.format('YYYY-MM-DD') } : {}),
        };
    });

    readonly #insights = modelResource(this.#filters, (f) => this.#service.showInsights(f));
    readonly insights = this.#insights.value;
    readonly loading = computed(() => this.#insights.isLoading() && !this.insights());
    readonly actions = linkedSignal(() => this.insights()?.actions ?? []);

    readonly hasImpact = computed(() => (this.insights()?.summary.impact_hours ?? 0) > 0);
    readonly maxTopicWeight = computed(() => Math.max(1, ...(this.insights()?.topics ?? []).flatMap(t => [t.negative_projects.length, t.positive_projects.length])));
    readonly expandedTopics = signal(new Set<string>());
    readonly explainedShare = computed(() => {
        const summary = this.insights()?.summary;
        return summary?.overrun_hours ? Math.min(1, summary.impact_hours / summary.overrun_hours) : 0;
    });

    constructor() {
        this.#service.indexCategories().subscribe();
    }

    toggleTopic(id: string) {
        this.expandedTopics.update(set => {
            const next = new Set(set);
            if (!next.delete(id)) next.add(id);
            return next;
        });
    }

    reload() {
        this.#insights.reload();
    }

    resetPeriod() {
        this.period.set({ startDate: dayjs().subtract(12, 'months'), endDate: dayjs() });
    }

    toggleDone(action: DebriefAction) {
        action.toggleDone().subscribe(() => this.#dropFinished());
    }

    #dropFinished() {
        this.actions.update(list => list.filter(a => !a.isDone()));
    }

    onActionsResolved() {
        this.#dropFinished();
    }
}
