export const MODULES = ['marketing', 'products', 'hr', 'vacation', 'travel_expenses', 'calendar', 'sentinels'] as const;
export type ModuleKey = (typeof MODULES)[number];

export const MODULES_DISABLED = 'MODULES_DISABLED';

export interface ModulePreset {
    key: string;
    label: string;
    disabled: ModuleKey[];
}

export const MODULE_PRESETS = (): ModulePreset[] => [
    { key: 'team', label: $localize`:@@i18n.settings.modules.presetTeam:team / agency`, disabled: [] },
    { key: 'solo', label: $localize`:@@i18n.settings.modules.presetSolo:sole proprietor`, disabled: ['hr', 'vacation', 'sentinels'] },
];

export const parseDisabledModules = (raw: unknown): ModuleKey[] => {
    try {
        const parsed = typeof raw === 'string' ? JSON.parse(raw) : raw;
        return Array.isArray(parsed) ? parsed.filter((_): _ is ModuleKey => MODULES.includes(_)) : [];
    } catch {
        return [];
    }
};
