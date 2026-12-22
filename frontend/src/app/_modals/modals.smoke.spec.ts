import type { Type } from '@angular/core';
import { renderComponent } from '@testing/component-test';
import { ModalContactListLabelsComponent } from '@app/_modals/modal-contact-list-labels/modal-contact-list-labels.component';
import { ModalContactListDhlComponent } from '@app/_modals/modal-contact-list-dhl/modal-contact-list-dhl.component';
import { ModalSelectInvoiceItemComponent } from '@app/_modals/modal-select-invoice-item/modal-select-invoice-item.component';

const components: [string, Type<unknown>][] = [
    ['ModalContactListLabelsComponent', ModalContactListLabelsComponent],
    ['ModalContactListDhlComponent', ModalContactListDhlComponent],
    ['ModalSelectInvoiceItemComponent', ModalSelectInvoiceItemComponent],
];

// Every component here loads through the Resource API. Nothing resolves under the testing
// HTTP backend, so this asserts only that the loading state renders without throwing.
describe('modals renders', () => {
    it.each(components)('%s', (_name, component) => {
        expect(renderComponent(component).nativeElement).toBeTruthy();
    });
});
