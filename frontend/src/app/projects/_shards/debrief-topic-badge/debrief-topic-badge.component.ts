import { Component, computed, input, output } from '@angular/core';
import { NgbDropdownModule } from '@ng-bootstrap/ng-bootstrap';
import { DEBRIEF_SIDES, DebriefProblemCategory, DebriefSide } from '@models/project/debrief-problem-category.model';
import { DebriefProblem } from '@models/project/debrief-problem.model';
import { DebriefPositive } from '@models/project/debrief-positive.model';
import { Serializable } from '@models/_core/serializable';
import { Dictionary } from '@constants/constants';

@Component({
    selector: 'debrief-topic-badge',
    imports: [NgbDropdownModule],
    templateUrl: './debrief-topic-badge.component.html',
    styleUrls: ['./debrief-topic-badge.component.scss'],
    host: {
        '(click)': 'editable() && $event.stopPropagation()',
        '(keydown.enter)': 'editable() && $event.stopPropagation()',
        '(keydown.space)': 'editable() && $event.stopPropagation()',
    },
})
export class DebriefTopicBadgeComponent {
    item = input.required<DebriefProblem | DebriefPositive>();
    editable = input(false);
    showTopic = input(true);
    changed = output<void>();

    readonly topics = DebriefProblemCategory.topics;
    readonly sides = DEBRIEF_SIDES;

    topic = computed(() => {
        const id = this.item().snapshot()['debrief_problem_category_id'];
        return this.topics().find(t => t.id == id);
    });
    side = computed(() => DEBRIEF_SIDES.find(s => s.id === this.item().snapshot()['side']));

    setTopic(topic: DebriefProblemCategory) {
        this.#update({ debrief_problem_category_id: topic.id });
    }

    setSide(side: DebriefSide | null) {
        this.#update({ side });
    }

    #update(changes: Dictionary) {
        const item: Serializable = this.item();
        item.update(changes, true).subscribe(() => this.changed.emit());
    }
}
