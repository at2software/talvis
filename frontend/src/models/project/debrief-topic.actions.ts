import { NxAction } from '@models/_core/nx.actions';
import { DEBRIEF_SIDES, DebriefProblemCategory } from './debrief-problem-category.model';
import type { DebriefProblem } from './debrief-problem.model';
import type { DebriefPositive } from './debrief-positive.model';

export const DebriefTopicActions = (that: DebriefProblem | DebriefPositive): NxAction[] => [
    {
        title: $localize`:@@i18n.debrief.setTopic:set topic`,
        group: true,
        children: () => DebriefProblemCategory.topics().map(topic => ({
            title: topic.name,
            group: true,
            action: () => that.update({ debrief_problem_category_id: topic.id }),
        })),
    },
    {
        title: $localize`:@@i18n.debrief.setSide:set side`,
        group: true,
        children: () => [
            ...DEBRIEF_SIDES.map(side => ({
                title: side.name,
                group: true,
                action: () => that.update({ side: side.id }),
            })),
            { title: $localize`:@@i18n.common.none:none`, group: true, action: () => that.update({ side: null }) },
        ],
    },
];
