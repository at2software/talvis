import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { GlobalService } from '@models/global.service';
import { Param } from '@models/param/param.model';
import { MODULE_PRESETS, MODULES, MODULES_DISABLED, ModuleKey } from '@constants/modules';
import { ScrollbarComponent } from '@app/app/scrollbar/scrollbar.component';

interface ModuleOption {
    key: ModuleKey;
    label: string;
    description: string;
}

@Component({
    selector: 'app-settings-modules',
    templateUrl: './settings-modules.component.html',
    imports: [ScrollbarComponent],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SettingsModulesComponent {
    readonly #global = inject(GlobalService);

    readonly presets = MODULE_PRESETS();
    readonly modules: ModuleOption[] = [
        { key: 'marketing', label: $localize`:@@i18n.common.marketing:marketing`, description: $localize`:@@i18n.settings.modules.marketingDescription:campaigns, prospects and marketing tasks` },
        { key: 'products', label: $localize`:@@i18n.common.products:products`, description: $localize`:@@i18n.settings.modules.productsDescription:product catalogue and pricing` },
        { key: 'hr', label: $localize`:@@i18n.common.team:team`, description: $localize`:@@i18n.settings.modules.hrDescription:team management, workload, employment and team widgets` },
        { key: 'vacation', label: $localize`:@@i18n.settings.modules.vacation:vacation & absences`, description: $localize`:@@i18n.settings.modules.vacationDescription:vacation requests, sick notes, chat status and automatic replies` },
        { key: 'travel_expenses', label: $localize`:@@i18n.profile.travelExpenses:travel expenses`, description: $localize`:@@i18n.settings.modules.travelExpensesDescription:travel expense reports in the profile` },
        { key: 'calendar', label: $localize`:@@i18n.common.calendar:calendar`, description: $localize`:@@i18n.settings.modules.calendarDescription:shared calendar module` },
        { key: 'sentinels', label: $localize`:@@i18n.common.sentinels:sentinels`, description: $localize`:@@i18n.settings.modules.sentinelsDescription:automated workflows (triggers are paused while disabled)` },
    ];

    readonly disabled = this.#global.disabledModules;
    readonly activePreset = computed(() => {
        const disabled = [...this.disabled()].sort().join();
        return this.presets.find((_) => [..._.disabled].sort().join() === disabled)?.key;
    });

    isEnabled = (key: ModuleKey) => !this.disabled().includes(key);

    applyPreset = (key: string) => this.#save(this.presets.find((_) => _.key === key)?.disabled ?? []);

    toggle = (key: ModuleKey) => this.#save(this.isEnabled(key) ? [...this.disabled(), key] : this.disabled().filter((_) => _ !== key));

    #save(disabled: ModuleKey[]) {
        const ordered = MODULES.filter((_) => disabled.includes(_));
        this.#global.setDisabledModules(ordered);
        Param.write(`params/${MODULES_DISABLED}`, JSON.stringify(ordered)).subscribe();
    }
}
