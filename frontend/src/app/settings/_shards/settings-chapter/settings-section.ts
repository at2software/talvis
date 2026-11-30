import { Directive, inject, input, Signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { ActivatedRoute, NavigationEnd, Router } from '@angular/router';
import { filter, map, startWith } from 'rxjs';

export interface SettingsSection {
    key: string;
    label: string;
    roles?: string;
}

export function activeSettingsSection(): Signal<string | undefined> {
    const router = inject(Router);
    const route = inject(ActivatedRoute);
    return toSignal(
        router.events.pipe(
            filter((_) => _ instanceof NavigationEnd),
            startWith(null),
            map(() => route.snapshot.firstChild?.url[0]?.path),
        ),
        { requireSync: true },
    );
}

@Directive({
    selector: '[settingsSection]',
    host: { '[class.d-none]': 'settingsSection() !== active()' },
})
export class SettingsSectionDirective {
    readonly settingsSection = input.required<string>();
    protected readonly active = activeSettingsSection();
}
