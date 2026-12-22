import { renderComponent } from '@testing/component-test';
import { ServicePeriodCardComponent } from './service-period-card.component';

const type = (element: HTMLElement, id: string, value: string) => {
    const field = element.querySelector<HTMLInputElement>('#' + id)!;
    field.value = value;
    field.dispatchEvent(new Event('change'));
};

describe('service period card', () => {
    it('collects the period', () => {
        const fixture = renderComponent(ServicePeriodCardComponent);
        type(fixture.nativeElement, 'servicePeriodFrom', '2026-11-02');
        type(fixture.nativeElement, 'servicePeriodTo', '2026-11-20');
        expect(fixture.componentInstance.period()).toEqual({ from: '2026-11-02', to: '2026-11-20' });
    });

    it('explains the missing date of prepayment invoices', () => {
        expect(renderComponent(ServicePeriodCardComponent, { inputs: { isPrepayment: true } }).nativeElement.textContent).toContain('no service date');
        expect(renderComponent(ServicePeriodCardComponent).nativeElement.textContent).toContain('today');
    });
});
