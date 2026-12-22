import { Dictionary } from '@constants/constants';

export interface ServicePeriod {
    from: string;
    to: string;
}

export const EMPTY_SERVICE_PERIOD: ServicePeriod = { from: '', to: '' };

export const withServiceStart = (period: ServicePeriod, from: string): ServicePeriod => ({ from, to: from && period.to >= from ? period.to : '' });

export const withServiceEnd = (period: ServicePeriod, to: string): ServicePeriod => {
    if (!to) return { ...period, to: '' };
    return { from: period.from && period.from <= to ? period.from : to, to };
};

export const servicePeriodParams = ({ from, to }: ServicePeriod): Dictionary<string> => ({
    ...(from ? { service_from: from } : {}),
    ...(from && to ? { service_to: to } : {}),
});
