import { nx } from '@models/_core/nx-bridge';

const FALLBACK_VAT_RATE = 19;

export const isSmallBusiness = (): boolean => Number(nx()?.global?.setting('INVOICE_SMALL_BUSINESS') ?? 0) > 0;

export const defaultVatRate = (): number => {
    if (isSmallBusiness()) return 0;
    const setting = nx()?.global?.setting('INVOICE_DEFAULT_VAT');
    const rate = setting === undefined || setting === null || setting === '' ? NaN : Number(setting);
    return Number.isFinite(rate) ? rate : FALLBACK_VAT_RATE;
};
