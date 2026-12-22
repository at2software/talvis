import { renderComponent } from '@testing/component-test';
import { Expense } from '@models/expense/expense.model';
import { ModalEditExpenseComponent } from '@app/_modals/modal-edit-expense/modal-edit-expense.component';
import { Company } from '@models/company/company.model';
import { ModalEditVcardComponent } from '@app/_modals/modal-edit-vcard/modal-edit-vcard.component';

describe('edit modals render', () => {
    it('ModalEditExpenseComponent', () => {
        const expense = Expense.fromJson({ id: '1', name: 'hosting', price: 12 });
        const fixture = renderComponent(ModalEditExpenseComponent, {
            tables: { expenses: ['name', 'price', 'repeat', 'category_id', 'starts_at', 'matching_string'] },
            setup: (modal) => modal.init(expense),
        });

        expect(fixture.nativeElement.textContent).toContain('hosting');
    });

    it('ModalEditVcardComponent', () => {
        const company = Company.fromJson({ id: '1', vcard: 'FN:ACME GmbH\nORG:ACME GmbH\n' });
        const fixture = renderComponent(ModalEditVcardComponent, {
            setup: (modal) => modal.init(company),
        });

        expect(fixture.nativeElement.textContent).toContain('ACME GmbH');
    });
});
