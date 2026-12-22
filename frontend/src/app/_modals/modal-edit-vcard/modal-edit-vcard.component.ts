import { ChangeDetectionStrategy, Component, signal } from '@angular/core';
import { NgbModalOptions } from '@ng-bootstrap/ng-bootstrap';
import { ModalBaseComponent } from '../modal-base.component';
import { Company } from '@models/company/company.model';
import { CompanyContact } from '@models/company/company-contact.model';
import { VcardComponent } from '@app/customers/_shards/vcard/vcard.component';

@Component({
    changeDetection: ChangeDetectionStrategy.OnPush,
    selector: 'modal-edit-vcard',
    templateUrl: './modal-edit-vcard.component.html',
    imports: [VcardComponent],
})
export class ModalEditVcardComponent extends ModalBaseComponent<void> {
    static override modalOptions: NgbModalOptions = { size: 'lg' };

    readonly company = signal<Company | undefined>(undefined);
    readonly contact = signal<CompanyContact | undefined>(undefined);
    readonly employer = signal<Company | undefined>(undefined);

    init(object: Company | CompanyContact, employer?: Company): void {
        if (object instanceof CompanyContact) this.contact.set(object);
        else this.company.set(object);
        this.employer.set(employer);
    }

    onSuccess(): void {
        // noop
    }
}
