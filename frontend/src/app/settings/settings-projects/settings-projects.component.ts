import { ChangeDetectionStrategy, Component } from '@angular/core';
import { EXTENSIONS } from '@app/extensions';
import { SettingsChapterComponent } from '@app/settings/_shards/settings-chapter/settings-chapter.component';
import { SettingsSection, SettingsSectionDirective } from '@app/settings/_shards/settings-chapter/settings-section';
import { SettingsProjectsGeneralComponent } from './settings-projects-general/settings-projects-general.component';
import { SettingsProjectsNotificationsComponent } from './settings-projects-notifications/settings-projects-notifications.component';
import { SettingsProjectsStatesComponent } from './settings-projects-states/settings-projects-states.component';
import { SettingsProjectsMilestonesComponent } from './settings-projects-milestones/settings-projects-milestones.component';
import { SettingsProjectsLeadsComponent } from './settings-projects-leads/settings-projects-leads.component';

@Component({
    selector: 'app-settings-projects',
    templateUrl: './settings-projects.component.html',
    imports: [
        SettingsChapterComponent,
        SettingsSectionDirective,
        SettingsProjectsGeneralComponent,
        SettingsProjectsNotificationsComponent,
        SettingsProjectsStatesComponent,
        SettingsProjectsMilestonesComponent,
        SettingsProjectsLeadsComponent,
    ],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SettingsProjectsComponent {
    readonly sections: SettingsSection[] = [
        { key: 'general', label: $localize`:@@i18n.common.general:general` },
        { key: 'notifications', label: $localize`:@@i18n.settings.notifications:notifications` },
        { key: 'states', label: $localize`:@@i18n.project.projectStates:project states` },
        { key: 'milestones', label: $localize`:@@i18n.common.milestones:milestones` },
        { key: 'leads', label: $localize`:@@i18n.project.leadSources:lead sources` },
        ...EXTENSIONS.flatMap((_) => _.projectSettingsLinks ?? []).map((_) => ({ key: _.link, label: _.label, roles: _.roles })),
    ];
}
