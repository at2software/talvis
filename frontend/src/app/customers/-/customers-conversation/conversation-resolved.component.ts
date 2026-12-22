import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { CustomerDetailGuard } from '@app/customers/customers.details.guard';
import { CustomersConversationComponent } from './customers-conversation.component';

@Component({
    changeDetection: ChangeDetectionStrategy.OnPush,
    selector: 'conversation-resolved',
    template: `<customers-conversation [company]="guard.object()" />`,
    imports: [CustomersConversationComponent],
})
export class ConversationResolvedComponent {
    protected guard = inject(CustomerDetailGuard);
}
