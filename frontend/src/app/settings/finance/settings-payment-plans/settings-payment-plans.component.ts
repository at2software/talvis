import { ChangeDetectionStrategy, Component, viewChild } from '@angular/core';
import { NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { PaymentPlanTiersEditorComponent } from '@shards/payment-plan-editor/payment-plan-tiers-editor.component';

@Component({
    selector: 'settings-payment-plans',
    templateUrl: './settings-payment-plans.component.html',
    imports: [PaymentPlanTiersEditorComponent, NgbTooltipModule],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SettingsPaymentPlansComponent {
    protected readonly tiersEditor = viewChild.required<PaymentPlanTiersEditorComponent>('tiersEditor');
    addTier = () => this.tiersEditor().addTier();
}
