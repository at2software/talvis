import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { GlobalService } from '@models/global.service';
import { PermissionsDirective } from '@directives/permissions.directive';
import { InputSettingsGroupComponent } from '@shards/input-group/input-settings-group.component';
import { InputSwitchGroupComponent } from '@shards/input-group/input-switch.component';
import { SettingsChapterComponent } from '@app/settings/_shards/settings-chapter/settings-chapter.component';
import { SettingsSection, SettingsSectionDirective } from '@app/settings/_shards/settings-chapter/settings-section';
import { SettingsPaymentPlansComponent } from './settings-payment-plans/settings-payment-plans.component';

@Component({
    selector: 'app-settings-finance',
    templateUrl: './settings-finance.component.html',
    imports: [SettingsChapterComponent, SettingsSectionDirective, PermissionsDirective, InputSettingsGroupComponent, InputSwitchGroupComponent, SettingsPaymentPlansComponent],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SettingsFinanceComponent {
    readonly sections: SettingsSection[] = [
        { key: 'invoices', label: $localize`:@@i18n.common.invoices:invoices`, roles: 'invoicing' },
        { key: 'numbers', label: $localize`:@@i18n.settings.numberRanges:number ranges`, roles: 'invoicing|project_manager' },
        { key: 'dunning', label: $localize`:@@i18n.settings.dunning:dunning`, roles: 'invoicing' },
        { key: 'payment-plans', label: $localize`:@@i18n.payment.paymentPlans:payment plans`, roles: 'project_manager' },
        { key: 'accounting', label: $localize`:@@i18n.invoice.accounting:accounting`, roles: 'invoicing' },
    ];

    #global = inject(GlobalService);

    readonly currency = computed(() => this.#global.currencySymbol());
    readonly hours = computed(() => this.#global.setting('INVOICE_HOUR_UNIT'));
    readonly days = computed(() => this.#global.setting('INVOICE_DAY_UNIT'));
    readonly percent = computed(() => this.#global.setting('INVOICE_PERC_UNIT'));
}
