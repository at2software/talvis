import { ChangeDetectionStrategy, Component } from '@angular/core';
import { SettingsChapterComponent } from '@app/settings/_shards/settings-chapter/settings-chapter.component';
import { SettingsSection, SettingsSectionDirective } from '@app/settings/_shards/settings-chapter/settings-section';
import { SettingsConnectorsComponent } from '@app/settings/settings-connectors/settings-connectors.component';
import { SettingsWebhooksComponent } from '@app/settings/settings-webhooks/settings-webhooks.component';

@Component({
    selector: 'app-settings-integrations',
    templateUrl: './settings-integrations.component.html',
    imports: [SettingsChapterComponent, SettingsSectionDirective, SettingsConnectorsComponent, SettingsWebhooksComponent],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SettingsIntegrationsComponent {
    readonly sections: SettingsSection[] = [
        { key: 'connectors', label: $localize`:@@i18n.common.connectors:connectors` },
        { key: 'webhooks', label: $localize`:@@i18n.webhooks.title:webhooks` },
    ];
}
