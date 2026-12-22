import { signal } from '@angular/core';
import { Serializable } from '@models/_core/serializable';
import { Model } from '@constants/model/type-discriminators';

export type DebriefSide = 'customer' | 'internal' | 'third_party';

export const DEBRIEF_SIDES: { id: DebriefSide; name: string; icon: string }[] = [
    { id: 'customer', name: $localize`:@@i18n.debrief.sideCustomer:customer`, icon: 'person' },
    { id: 'internal', name: $localize`:@@i18n.debrief.sideInternal:internal`, icon: 'home' },
    { id: 'third_party', name: $localize`:@@i18n.debrief.sideThirdParty:third party`, icon: 'hub' },
];

@Model('DebriefProblemCategory')
export class DebriefProblemCategory extends Serializable {
    static override API_PATH = (): string => 'debrief_problem_categories';
    static readonly topics = signal<DebriefProblemCategory[]>([]);

    name: string = '';
    color: string = '#6c757d';
    categoryIcon: string = 'folder';
    position: number = 0;
}
