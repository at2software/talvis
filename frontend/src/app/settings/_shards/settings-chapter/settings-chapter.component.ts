import { ChangeDetectionStrategy, Component, computed, effect, inject, input } from '@angular/core';
import { ActivatedRoute, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { ScrollbarComponent } from '@app/app/scrollbar/scrollbar.component';
import { GlobalService } from '@models/global.service';
import { activeSettingsSection, SettingsSection } from './settings-section';

@Component({
    selector: 'settings-chapter',
    templateUrl: './settings-chapter.component.html',
    styleUrl: './settings-chapter.component.scss',
    imports: [ScrollbarComponent, RouterLink, RouterLinkActive, RouterOutlet],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SettingsChapterComponent {
    readonly sections = input.required<SettingsSection[]>();

    readonly #global = inject(GlobalService);
    readonly #router = inject(Router);
    readonly #route = inject(ActivatedRoute);
    readonly #active = activeSettingsSection();

    readonly visibleSections = computed(() => this.sections().filter((_) => !_.roles || (this.#global.user?.hasAnyRole(_.roles.split('|')) ?? false)));

    constructor() {
        effect(() => {
            const visible = this.visibleSections();
            if (visible.length && !visible.some((_) => _.key === this.#active())) {
                this.#router.navigate([visible[0].key], { relativeTo: this.#route, replaceUrl: true });
            }
        });
    }
}
