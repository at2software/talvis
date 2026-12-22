import { Routes } from '@angular/router';
import { PermissionsGuard } from '@guards/permissions.guard';
import { EXTENSIONS } from '@app/extensions';

const sections = (...extra: Routes): Routes => [...extra, { path: ':section', children: [] }, { path: '', children: [] }];

export const SETTINGS_ROUTES: Routes = [
    {
        path: '',
        loadComponent: () => import('./settings-nav.component').then((m) => m.SettingsNavComponent),
        children: [
            { path: 'invoices', redirectTo: 'finance' },
            { path: 'projects/quote', redirectTo: 'templates/quote' },
            { path: 'projects/payment-plans', redirectTo: 'finance/payment-plans' },
            { path: 'roles', redirectTo: 'users' },
            { path: 'vault', redirectTo: 'integrations/connectors' },
            { path: 'commands', redirectTo: 'system/commands' },
            { path: 'deletion-log', redirectTo: 'system/deletion-log' },
            {
                path: 'organization',
                loadComponent: () => import('./organization/settings-organization.component').then((m) => m.SettingsOrganizationComponent),
                children: sections(),
                title: $localize`:@@i18n.common.organization:organization`,
            },
            {
                path: 'users',
                loadComponent: () => import('./roles/roles.component').then((m) => m.UsersComponent),
                canActivate: [PermissionsGuard],
                data: { roles: 'admin', fallback: ['settings'] },
                title: $localize`:@@i18n.common.users:users`,
            },
            {
                path: 'projects',
                loadComponent: () => import('./settings-projects/settings-projects.component').then((m) => m.SettingsProjectsComponent),
                canActivate: [PermissionsGuard],
                data: { roles: 'project_manager', fallback: ['settings'] },
                children: sections(...EXTENSIONS.flatMap((_) => _.projectSettingsRoutes ?? [])),
                title: $localize`:@@i18n.settings.projectSettings:project settings`,
            },
            {
                path: 'finance',
                loadComponent: () => import('./finance/settings-finance.component').then((m) => m.SettingsFinanceComponent),
                canActivate: [PermissionsGuard],
                data: { roles: 'invoicing|project_manager', fallback: ['settings'] },
                children: sections(),
                title: $localize`:@@i18n.settings.finance:finance`,
            },
            {
                path: 'templates',
                loadComponent: () => import('./templates/settings-templates.component').then((m) => m.SettingsTemplatesComponent),
                children: sections(),
                title: $localize`:@@i18n.settings.templates:templates`,
            },
            {
                path: 'pdf',
                loadComponent: () => import('./pdf/settings-pdf.component').then((m) => m.SettingsPdfComponent),
                canActivate: [PermissionsGuard],
                data: { roles: 'admin', fallback: ['settings'] },
                title: $localize`:@@i18n.settings.pdf.title:PDF template`,
            },
            {
                path: 'modules',
                loadComponent: () => import('./modules/settings-modules.component').then((m) => m.SettingsModulesComponent),
                canActivate: [PermissionsGuard],
                data: { roles: 'admin', fallback: ['settings'] },
                title: $localize`:@@i18n.settings.modules.title:modules`,
            },
            {
                path: 'integrations',
                loadComponent: () => import('./integrations/settings-integrations.component').then((m) => m.SettingsIntegrationsComponent),
                canActivate: [PermissionsGuard],
                data: { roles: 'admin', fallback: ['settings'] },
                children: sections(),
                title: $localize`:@@i18n.settings.integrations:integrations`,
            },
            {
                path: 'system',
                loadComponent: () => import('./system/settings-system.component').then((m) => m.SettingsSystemComponent),
                canActivate: [PermissionsGuard],
                data: { roles: 'admin', fallback: ['settings'] },
                children: sections(),
                title: $localize`:@@i18n.settings.system:system`,
            },
            { path: '**', redirectTo: 'organization' },
        ],
    },
    { path: '**', redirectTo: '' },
];
