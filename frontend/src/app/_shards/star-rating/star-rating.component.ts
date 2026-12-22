import { Component, computed, input } from '@angular/core';
import { DecimalPipe } from '@angular/common';
import { NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';

@Component({
    selector: 'star-rating',
    imports: [DecimalPipe, NgbTooltipModule],
    template: `
        @let _rating = rating();
        @if (_rating !== null && _rating !== undefined) {
            <span class="stars" [ngbTooltip]="(_rating | number: '1.0-1') + ' / 5'">
                @for (star of stars(); track $index) {
                    <i [class.filled]="star !== 'star_border'">{{ star }}</i>
                }
            </span>
        } @else {
            <span class="text-muted">–</span>
        }
    `,
    styles: `
        :host { display: inline-flex; }
        .stars { display: inline-flex; white-space: nowrap; }
        i { font-size: 1rem; color: rgba(var(--tv-ink-rgb), .25); }
        i.filled { color: var(--tv-accent-yellow); }
    `,
})
export class StarRatingComponent {
    rating = input<number | null | undefined>(null);

    stars = computed(() => {
        const halves = Math.round((this.rating() ?? 0) * 2);
        return [1, 2, 3, 4, 5].map(i => (halves >= i * 2 ? 'star' : halves === i * 2 - 1 ? 'star_half' : 'star_border'));
    });
}
