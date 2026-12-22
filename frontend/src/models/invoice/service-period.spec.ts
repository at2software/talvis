import { EMPTY_SERVICE_PERIOD, servicePeriodParams, withServiceEnd, withServiceStart } from './service-period';

describe('service period', () => {
    it('sends nothing while empty', () => {
        expect(servicePeriodParams(EMPTY_SERVICE_PERIOD)).toEqual({});
    });

    it('sends a single day or a period', () => {
        expect(servicePeriodParams({ from: '2026-11-02', to: '' })).toEqual({ service_from: '2026-11-02' });
        expect(servicePeriodParams({ from: '2026-11-02', to: '2026-11-20' })).toEqual({ service_from: '2026-11-02', service_to: '2026-11-20' });
    });

    it('never ends before it starts', () => {
        expect(withServiceStart({ from: '2026-11-02', to: '2026-11-20' }, '2026-12-01')).toEqual({ from: '2026-12-01', to: '' });
        expect(withServiceEnd({ from: '2026-11-20', to: '' }, '2026-11-02')).toEqual({ from: '2026-11-02', to: '2026-11-02' });
        expect(withServiceEnd(EMPTY_SERVICE_PERIOD, '2026-11-02')).toEqual({ from: '2026-11-02', to: '2026-11-02' });
    });
});
