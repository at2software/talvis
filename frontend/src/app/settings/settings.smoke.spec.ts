import type { Type } from '@angular/core';
import { renderComponent } from '@testing/component-test';
import { User } from '@models/user/user.model';
import { SettingsCommandsComponent } from '@app/settings/commands/settings-commands.component';
import { SettingsOrganizationComponent } from '@app/settings/organization/settings-organization.component';
import { SettingsFinanceComponent } from '@app/settings/finance/settings-finance.component';
import { SettingsTemplatesComponent } from '@app/settings/templates/settings-templates.component';
import { SettingsProjectsComponent } from '@app/settings/settings-projects/settings-projects.component';
import { SettingsIntegrationsComponent } from '@app/settings/integrations/settings-integrations.component';
import { SettingsSystemComponent } from '@app/settings/system/settings-system.component';
import { SettingsPdfComponent } from '@app/settings/pdf/settings-pdf.component';
import { UsersComponent } from '@app/settings/roles/roles.component';
import { SettingsConnectorsComponent } from '@app/settings/settings-connectors/settings-connectors.component';
import { SettingsModulesComponent } from '@app/settings/modules/settings-modules.component';
import { SettingsProjectsNotificationsComponent } from '@app/settings/settings-projects/settings-projects-notifications/settings-projects-notifications.component';

const components: [string, Type<unknown>][] = [
    ['SettingsCommandsComponent', SettingsCommandsComponent],
    ['SettingsOrganizationComponent', SettingsOrganizationComponent],
    ['SettingsFinanceComponent', SettingsFinanceComponent],
    ['SettingsTemplatesComponent', SettingsTemplatesComponent],
    ['SettingsProjectsComponent', SettingsProjectsComponent],
    ['SettingsIntegrationsComponent', SettingsIntegrationsComponent],
    ['SettingsSystemComponent', SettingsSystemComponent],
    ['SettingsPdfComponent', SettingsPdfComponent],
    ['UsersComponent', UsersComponent],
    ['SettingsConnectorsComponent', SettingsConnectorsComponent],
    ['SettingsProjectsNotificationsComponent', SettingsProjectsNotificationsComponent],
    ['SettingsModulesComponent', SettingsModulesComponent],
];

// Every component here loads through the Resource API. Nothing resolves under the testing
// HTTP backend, so this asserts only that the loading state renders without throwing.
describe('settings renders', () => {
    it.each(components)('%s', (_name, component) => {
        expect(renderComponent(component, { global: { user: User.fromJson({ id: '1', name: 'Thomas' }) } }).nativeElement).toBeTruthy();
    });
});
