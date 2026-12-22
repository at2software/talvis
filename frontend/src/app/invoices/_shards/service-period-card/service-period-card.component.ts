import { ChangeDetectionStrategy, Component, input, model } from '@angular/core';
import { EMPTY_SERVICE_PERIOD, ServicePeriod, withServiceEnd, withServiceStart } from '@models/invoice/service-period';

@Component({
    selector: 'service-period-card',
    changeDetection: ChangeDetectionStrategy.OnPush,
    templateUrl: './service-period-card.component.html',
})
export class ServicePeriodCardComponent {
    readonly period = model<ServicePeriod>(EMPTY_SERVICE_PERIOD);
    readonly isPrepayment = input(false);

    onStart = (event: Event) => this.period.update((_) => withServiceStart(_, (event.target as HTMLInputElement).value));
    onEnd = (event: Event) => this.period.update((_) => withServiceEnd(_, (event.target as HTMLInputElement).value));
}
