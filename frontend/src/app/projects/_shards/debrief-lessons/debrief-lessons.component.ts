import { Component, computed, inject, input } from '@angular/core';
import { NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { DebriefService } from '@models/project/debrief.service';
import { modelResource } from '@models/http/model-resource';
import { Nx } from '@app/nx/nx.directive';
import { AvatarComponent } from '@shards/avatar/avatar.component';
import { DebriefDeviationComponent } from '@app/projects/_shards/debrief-deviation/debrief-deviation.component';
import { DEBRIEF_SIDES } from '@models/project/debrief-problem-category.model';

@Component({
    selector: 'debrief-lessons',
    imports: [NgbTooltipModule, Nx, AvatarComponent, DebriefDeviationComponent],
    templateUrl: './debrief-lessons.component.html',
})
export class DebriefLessonsComponent {
    projectId = input<string>();

    #service = inject(DebriefService);
    readonly #lessons = modelResource(() => this.projectId() || undefined, (id) => this.#service.showProjectLessons(id));
    readonly lessons = computed(() => {
        const lessons = this.#lessons.value();
        const hasCustomerFacts = lessons?.customer && (lessons.customer.median_overrun_ratio !== null || lessons.customer.support_hours > 0);
        return lessons && (hasCustomerFacts || lessons.actions.length || lessons.problems.length) ? lessons : undefined;
    });

    sideOf = (side: string | null) => DEBRIEF_SIDES.find(s => s.id === side);

    customerBasis = (count: number) => $localize`:@@i18n.debrief.customerBasis:median of ${count}:count: debriefed fixed-price projects`;
}
