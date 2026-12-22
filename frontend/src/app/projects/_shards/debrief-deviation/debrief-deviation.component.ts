import { Component, computed, input } from '@angular/core';

export const formatDeviation = (ratio: number | null | undefined): string => {
    if (ratio === null || ratio === undefined) return '–';
    const pct = Math.round(ratio * 100);
    return `${pct > 0 ? '+' : ''}${pct} %`;
};

export const deviationColor = (ratio: number | null | undefined): string => {
    if (ratio === null || ratio === undefined) return 'grey';
    if (ratio > 0.1) return 'red';
    if (ratio > 0) return 'orange';
    return 'green';
};

@Component({
    selector: 'debrief-deviation',
    template: `
        <span class="text-nowrap" [style.color]="'var(--tv-accent-' + color() + ')'">{{ label() }}</span>
        @if (bar()) {
            <div class="deviation-track"><div class="deviation-bar" [style.width.%]="width()" [style.background-color]="'var(--tv-accent-' + color() + ')'"></div></div>
        }
    `,
    styles: `
        :host { display: flex; align-items: center; gap: .5rem; }
        .deviation-track { flex: 1; min-width: 40px; height: 4px; border-radius: 2px; background: rgba(var(--tv-ink-rgb), .08); }
        .deviation-bar { height: 100%; border-radius: 2px; }
    `,
})
export class DebriefDeviationComponent {
    ratio = input<number | null | undefined>(null);
    bar = input(false);

    label = computed(() => formatDeviation(this.ratio()));
    color = computed(() => deviationColor(this.ratio()));
    width = computed(() => Math.min(1, Math.abs(this.ratio() ?? 0)) * 100);
}
