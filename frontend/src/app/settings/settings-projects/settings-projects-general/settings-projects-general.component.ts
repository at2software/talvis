import { ChangeDetectionStrategy, Component } from '@angular/core';
import { InputSettingsGroupComponent } from '@shards/input-group/input-settings-group.component';

@Component({
    selector: 'settings-projects-general',
    templateUrl: './settings-projects-general.component.html',
    imports: [InputSettingsGroupComponent],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SettingsProjectsGeneralComponent {
    readonly years = $localize`:@@i18n.common.years:years`;
}
