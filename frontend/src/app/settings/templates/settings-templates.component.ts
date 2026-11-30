import { ChangeDetectionStrategy, Component, signal } from '@angular/core';
import { NgTemplateOutlet } from '@angular/common';
import { PermissionsDirective } from '@directives/permissions.directive';
import { ToolbarComponent } from '@app/app/toolbar/toolbar.component';
import { InputSettingsGroupComponent } from '@shards/input-group/input-settings-group.component';
import { TextParamEditorComponent } from '@shards/text-param-editor/text-param-editor.component';
import { ToolbarLocaleSelectorComponent, LocaleKey } from '@shards/toolbar-locale-selector/toolbar-locale-selector.component';
import { TabPlaceholderInfoComponent } from '@app/settings/_shards/tab-placeholder-info/tab-placeholder-info.component';
import { SettingsChapterComponent } from '@app/settings/_shards/settings-chapter/settings-chapter.component';
import { SettingsSection, SettingsSectionDirective } from '@app/settings/_shards/settings-chapter/settings-section';

@Component({
    selector: 'app-settings-templates',
    templateUrl: './settings-templates.component.html',
    imports: [
        NgTemplateOutlet,
        SettingsChapterComponent,
        SettingsSectionDirective,
        PermissionsDirective,
        ToolbarComponent,
        ToolbarLocaleSelectorComponent,
        InputSettingsGroupComponent,
        TextParamEditorComponent,
        TabPlaceholderInfoComponent,
    ],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SettingsTemplatesComponent {
    readonly sections: SettingsSection[] = [
        { key: 'quote', label: $localize`:@@i18n.common.quote:quote`, roles: 'project_manager' },
        { key: 'invoice', label: $localize`:@@i18n.settings.invoice:invoice`, roles: 'invoicing' },
        { key: 'reminder-1', label: $localize`:@@i18n.settings.firstReminder:1st reminder`, roles: 'invoicing' },
        { key: 'reminder-2', label: $localize`:@@i18n.settings.secondReminder:2nd reminder`, roles: 'invoicing' },
        { key: 'cancellation', label: $localize`:@@i18n.invoice.invoiceCancellation:invoice cancellation`, roles: 'invoicing' },
        { key: 'emails', label: $localize`:@@i18n.settings.emails:emails` },
    ];

    readonly previewLocale = signal<LocaleKey>('de-formal');

    readonly quoteIntro = $localize`:@@i18n.project.quoteIntroText:intro text — salutation and opening, above the price table`;
    readonly quoteClosing = $localize`:@@i18n.project.quoteClosingText:closing text — below the price table, including the signature; the acceptance block follows automatically`;
    readonly quoteLegal = $localize`:@@i18n.project.quoteLegalText:terms & conditions — annexed on its own page, small type, two columns`;
    readonly intro = $localize`:@@i18n.settings.introText:intro text — above the item table`;
    readonly closing = $localize`:@@i18n.settings.closingText:closing text — below the item table`;
    readonly approved = $localize`:@@i18n.common.approved:approved`;
    readonly denied = $localize`:@@i18n.common.denied:denied`;
}
