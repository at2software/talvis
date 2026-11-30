import { ChangeDetectionStrategy, Component } from '@angular/core';
import { SettingsChapterComponent } from '@app/settings/_shards/settings-chapter/settings-chapter.component';
import { SettingsSection, SettingsSectionDirective } from '@app/settings/_shards/settings-chapter/settings-section';
import { SettingsCommandsComponent } from '@app/settings/commands/settings-commands.component';
import { SettingsDeletionLogComponent } from '@app/settings/deletion-log/settings-deletion-log.component';

@Component({
    selector: 'app-settings-system',
    templateUrl: './settings-system.component.html',
    imports: [SettingsChapterComponent, SettingsSectionDirective, SettingsCommandsComponent, SettingsDeletionLogComponent],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SettingsSystemComponent {
    readonly sections: SettingsSection[] = [
        { key: 'commands', label: $localize`:@@i18n.settings.commands:commands` },
        { key: 'deletion-log', label: $localize`:@@i18n.settings.deletionLog:deletion log` },
    ];
}
