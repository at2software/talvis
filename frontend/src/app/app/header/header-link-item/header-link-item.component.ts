import { ChangeDetectionStrategy, Component, computed, effect, inject, input } from '@angular/core';
import { RouterModule } from '@angular/router';
import { GlobalService } from '@models/global.service';
import { ModuleKey } from '@constants/modules';

@Component({
    selector: 'header-link-item',
    templateUrl: './header-link-item.component.html',
    styleUrls: ['./header-link-item.component.scss'],
    host: { class: 'nav-item capitalize d-flex', 'tab-index': '-1' },
    imports: [RouterModule],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class HeaderLinkItemComponent {
    routerLink = input<string>();
    ngbTooltip = input<string>();
    roles = input<string>();
    module = input<ModuleKey>();
    title = input<string>();
    exact = input(true);
    active = input<boolean>();

    global = inject(GlobalService);
    routerLinkActiveOptions = { exact: false };

    readonly allowed = computed(() => {
        const module = this.module();
        if (module && !this.global.moduleEnabled(module)) return false;
        const roles = this.roles();
        return !roles || (this.global.user?.hasAnyRole(roles.split('|')) ?? false);
    });

    constructor() {
        effect(() => (this.routerLinkActiveOptions.exact = this.routerLink() == '.'));
    }
}
